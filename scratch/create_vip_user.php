<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$role = \App\Models\VaiTro::where('ten', 'vip')->first();
if (!$role) {
    $role = \App\Models\VaiTro::create(['ten' => 'vip']);
}

// Gán quyền cho vai trò VIP nếu chưa có
$quyenKm = \App\Models\QuyenHan::where('ten', 'quan_ly_khuyen_mai_ai')->first();
if ($quyenKm && !$role->quyenHan()->where('quyen_han_id', $quyenKm->id)->exists()) {
    $role->quyenHan()->attach($quyenKm->id);
}

$user = \App\Models\User::updateOrCreate(
    ['email' => 'vip@quanmoi.com'],
    [
        'ho_ten' => 'Thành Viên VIP',
        'mat_khau' => \Illuminate\Support\Facades\Hash::make('123456'),
        'vai_tro_id' => $role->id,
        'so_dien_thoai' => '0988889999',
        'trang_thai' => 'hoat_dong',
        'da_xac_thuc' => true,
        'ngay_xac_thuc' => now(),
        'so_du' => 1000000,
        'gioi_tinh' => 'nam',
        'dia_chi' => 'TP. Hồ Chí Minh',
    ]
);

echo "SUCCESS: User ID = " . $user->id . " | Email = " . $user->email . " | Role = " . $role->ten . "\n";

try {
    app(\App\Services\ElasticAdminSearchService::class)->syncUser($user);
    echo "Elasticsearch synced successfully.\n";
} catch (\Throwable $e) {
    echo "Elasticsearch sync notice: " . $e->getMessage() . "\n";
}
