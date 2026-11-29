<?php

namespace Tests\Feature\Admin;

use App\Models\Quan;
use App\Models\User;
use App\Models\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrudNguoiDungTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $this->seed(\Database\Seeders\VaiTroSeeder::class);
    }

    public function test_non_admin_user_cannot_access_admin_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/admin/nguoi-dung');
        $response->assertStatus(403);
    }

    public function test_admin_can_access_user_management(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $response = $this->actingAs($admin)->get('/admin/nguoi-dung');
        $response->assertStatus(200);
        $response->assertSee('Quản Lý Người Dùng');
    }

    public function test_admin_can_update_user_info(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create([
            'ho_ten' => 'Old Name',
            'email' => 'old@example.com'
        ]);

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id, [
            'ho_ten' => 'Updated Name',
            'email' => 'updated@example.com',
            'so_dien_thoai' => '0911223344',
            'trang_thai' => 'hoat_dong',
        ]);

        $response->assertRedirect(route('admin.nguoi-dung.index'));

        $this->assertDatabaseHas('nguoi_dung', [
            'id' => $user->id,
            'ho_ten' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);
    }

    public function test_admin_can_update_individual_fields_with_empty_password_and_default_role(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create([
            'ho_ten' => 'Messi',
            'email' => 'messi@quanmoi.com',
            'so_dien_thoai' => '0987654321',
            'vai_tro_id' => null,
            'trang_thai' => 'hoat_dong',
        ]);

        // Giả lập admin chỉ click vào ô Số điện thoại sửa số mới, để trống mật khẩu và giữ vai trò mặc định
        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id, [
            'ho_ten' => 'Messi',
            'email' => 'messi@quanmoi.com',
            'so_dien_thoai' => '0912345678',
            'vai_tro_id' => '', // Gửi chuỗi rỗng do chọn "-- Mặc định --"
            'trang_thai' => 'hoat_dong',
            'da_xac_thuc' => 0,
            'mat_khau' => '', // Gửi chuỗi rỗng do bỏ trống ô mật khẩu
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.nguoi-dung.index'));

        $this->assertEquals('0912345678', $user->fresh()->so_dien_thoai);
        $this->assertNull($user->fresh()->vai_tro_id);
    }

    public function test_admin_can_update_all_user_fields_including_gender_dob_address_and_balance(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create([
            'ho_ten' => 'Messi Nguyen',
            'email' => 'messi@example.com',
            'gioi_tinh' => 'nam',
            'dia_chi' => 'Hà Nội',
            'so_du' => 0,
        ]);

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id, [
            'ho_ten' => 'Lionel Messi',
            'email' => 'messi_new@example.com',
            'so_dien_thoai' => '0987654321',
            'gioi_tinh' => 'nam',
            'ngay_sinh' => '1987-06-24',
            'dia_chi' => 'Quận 1, TP. Hồ Chí Minh',
            'so_du' => 500000,
            'trang_thai' => 'hoat_dong',
            'da_xac_thuc' => 1,
        ]);

        $response->assertRedirect(route('admin.nguoi-dung.index'));

        $fresh = $user->fresh();
        $this->assertEquals('Lionel Messi', $fresh->ho_ten);
        $this->assertEquals('messi_new@example.com', $fresh->email);
        $this->assertEquals('0987654321', $fresh->so_dien_thoai);
        $this->assertEquals('nam', $fresh->gioi_tinh);
        $this->assertEquals('1987-06-24', $fresh->ngay_sinh ? \Carbon\Carbon::parse($fresh->ngay_sinh)->format('Y-m-d') : null);
        $this->assertEquals('Quận 1, TP. Hồ Chí Minh', $fresh->dia_chi);
        $this->assertEquals(500000, (int) $fresh->so_du);
        $this->assertTrue((bool) $fresh->da_xac_thuc);
    }

    public function test_admin_can_update_user_avatar(): void
    {
        \Illuminate\Support\Facades\Storage::fake('uploads');
        \Illuminate\Support\Facades\Storage::fake('public');

        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create();

        $file = \Illuminate\Http\UploadedFile::fake()->image('test_avatar.jpg', 200, 200);

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id, [
            'ho_ten' => $user->ho_ten,
            'email' => $user->email,
            'trang_thai' => 'hoat_dong',
            'anh_dai_dien' => $file,
        ]);

        $response->assertRedirect(route('admin.nguoi-dung.index'));

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->anh_dai_dien);
    }

    public function test_admin_can_soft_delete_user_and_lock_owned_venues(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $owner = User::factory()->create();

        $quan = Quan::create([
            'chu_quan_id' => $owner->id,
            'ten_quan' => 'Quán của Owner',
            'loai_hinh_kinh_doanh' => 'Quán ăn',
            'slug' => 'quan-cua-owner',
            'dia_chi_chi_tiet' => '123 Đường ABC',
            'so_dien_thoai' => '0901112223',
            'trang_thai' => 'da_duyet',
        ]);

        $response = $this->actingAs($admin)->delete('/admin/nguoi-dung/' . $owner->id);
        $response->assertRedirect(route('admin.nguoi-dung.index'));

        // Assert soft delete
        $this->assertSoftDeleted('nguoi_dung', ['id' => $owner->id], null, 'ngay_xoa');
        $this->assertSoftDeleted('quan', ['id' => $quan->id], null, 'ngay_xoa');
    }

    public function test_admin_can_restore_soft_deleted_user(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create();
        $user->delete();

        $this->assertSoftDeleted('nguoi_dung', ['id' => $user->id], null, 'ngay_xoa');

        $response = $this->actingAs($admin)->post('/admin/nguoi-dung/' . $user->id . '/restore');
        $response->assertRedirect(route('admin.nguoi-dung.index'));

        $this->assertNotSoftDeleted('nguoi_dung', ['id' => $user->id], null, 'ngay_xoa');
    }

    public function test_user_update_validation_messages_are_in_vietnamese(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id, [
            'ho_ten' => '',
            'email' => 'not-an-email',
            'trang_thai' => '',
        ]);

        $response->assertSessionHasErrors([
            'ho_ten' => 'Họ và tên người dùng không được để trống.',
            'email' => 'Địa chỉ email không đúng định dạng.',
            'trang_thai' => 'Trạng thái tài khoản không được để trống.',
        ]);
    }

    public function test_admin_cannot_self_lock_or_demote_themselves(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $admin->id, [
            'ho_ten' => 'Admin Self',
            'email' => 'admin@quanmoi.com',
            'trang_thai' => 'bi_khoa',
        ]);

        $response->assertSessionHasErrors([
            'trang_thai' => 'Không thể tự hạ quyền, khóa hoặc xóa tài khoản quản trị đang đăng nhập.',
        ]);
    }

    public function test_admin_can_toggle_tick_xanh(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create(['da_xac_thuc' => false]);

        $response = $this->actingAs($admin)->put('/admin/nguoi-dung/' . $user->id . '/toggle-xac-thuc');
        $response->assertRedirect();

        $this->assertTrue($user->fresh()->da_xac_thuc);
    }

    public function test_admin_delete_user_ajax_returns_user_name_not_id_in_message(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create(['ho_ten' => 'Người Dùng Kiểm Thử Xóa']);

        $response = $this->actingAs($admin)->deleteJson('/admin/nguoi-dung/' . $user->id);
        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'user_name' => 'Người Dùng Kiểm Thử Xóa',
            'message' => "Người dùng 'Người Dùng Kiểm Thử Xóa' đã bị xóa.",
        ]);
        $this->assertStringNotContainsString($user->id, $response->json('message'));
    }

    public function test_admin_restore_user_ajax_returns_user_name_in_message(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create(['ho_ten' => 'Khôi Phục User Mẫu']);
        $user->delete();

        $response = $this->actingAs($admin)->postJson('/admin/nguoi-dung/' . $user->id . '/restore');
        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'user_name' => 'Khôi Phục User Mẫu',
            'message' => "Đã khôi phục tài khoản 'Khôi Phục User Mẫu' và các quán liên quan thành công.",
        ]);
    }

    public function test_admin_force_delete_user_ajax_returns_user_name_in_message(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create(['ho_ten' => 'Xóa Vĩnh Viễn User Mẫu']);

        $response = $this->actingAs($admin)->deleteJson('/admin/nguoi-dung/' . $user->id . '/force');
        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'user_name' => 'Xóa Vĩnh Viễn User Mẫu',
            'message' => "Người dùng 'Xóa Vĩnh Viễn User Mẫu' đã bị xóa.",
        ]);
    }

    public function test_realtime_check_returns_deleted_user_name(): void
    {
        $adminRole = VaiTro::where('ten', 'admin')->first();
        $admin = User::factory()->create([
            'email' => 'admin@quanmoi.com',
            'vai_tro_id' => $adminRole?->id,
        ]);

        $user = User::factory()->create(['ho_ten' => 'Người Dùng Bị Xóa Kiểm Thử']);
        $this->actingAs($admin)->deleteJson('/admin/nguoi-dung/' . $user->id);

        $response = $this->actingAs($admin)->getJson('/admin/realtime-check');
        $response->assertOk();
        $response->assertJsonPath('latest_user_action.user_name', 'Người Dùng Bị Xóa Kiểm Thử');
        $response->assertJsonPath('latest_user_action.action', 'user.deleted');
    }
}
