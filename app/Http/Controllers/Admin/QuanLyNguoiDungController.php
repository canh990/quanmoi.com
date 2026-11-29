<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CapNhatNguoiDungRequest;
use App\Models\User;
use App\Models\VaiTro;
use App\Services\AdminAuditService;
use App\Services\UploadAnhService;
use App\Traits\HandlesCrudSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class QuanLyNguoiDungController extends Controller
{
    use HandlesCrudSecurity;

    public function __construct(
        private readonly AdminAuditService $adminAudit,
        private readonly UploadAnhService $uploadService
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);
        $query = User::with('vaiTro')->withTrashed();

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $esService = app(\App\Services\ElasticAdminSearchService::class);
            $esUserIds = $esService->searchUser($q);

            if ($esUserIds !== null && ! empty($esUserIds)) {
                $query->whereIn('id', $esUserIds);
                if (\Illuminate\Support\Facades\DB::getDriverName() === 'mysql') {
                    $escapedIds = implode("','", array_map('addslashes', $esUserIds));
                    $query->orderByRaw("FIELD(id, '{$escapedIds}')");
                }
            } else {
                $tokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [$q];
                $query->where(function ($sub) use ($q, $tokens) {
                    $sub->where('ho_ten', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('so_dien_thoai', 'like', "%{$q}%");

                    if (count($tokens) > 1) {
                        $sub->orWhere(function ($tokSub) use ($tokens) {
                            foreach ($tokens as $token) {
                                $tokSub->where(function ($w) use ($token) {
                                    $w->where('ho_ten', 'like', "%{$token}%")
                                      ->orWhere('email', 'like', "%{$token}%");
                                });
                            }
                        });
                    }
                });
            }
        }

        if ($request->filled('role')) {
            $query->where('vai_tro_id', $request->input('role'));
        }

        if ($request->input('status') === 'soft_deleted') {
            $query->onlyTrashed();
        } elseif ($request->filled('status')) {
            $query->whereNull('ngay_xoa')->where('trang_thai', $request->input('status'));
        }

        $rawXacThuc = $request->input('da_xac_thuc');
        if (! is_array($rawXacThuc) && $rawXacThuc !== null && $rawXacThuc !== '') {
            $query->where('da_xac_thuc', (bool) $rawXacThuc);
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();
        $roles = VaiTro::all();

        return view('admin.nguoi-dung.index', compact('users', 'roles'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', User::class);

        $sanitized = $this->sanitizeInput($request->all(), ['so_dien_thoai']);
        $request->merge($sanitized);

        $validated = $request->validate([
            'ho_ten' => 'required|string|max:191',
            'email' => 'required|email|max:191|unique:nguoi_dung,email',
            'mat_khau' => 'required|string|min:6|max:191',
            'so_dien_thoai' => 'nullable|string|max:20',
            'vai_tro_id' => 'nullable|exists:vai_tro,id',
            'trang_thai' => 'required|in:hoat_dong,bi_khoa',
            'da_xac_thuc' => 'nullable|boolean',
        ], [
            'ho_ten.required' => 'Họ tên người dùng không được để trống.',
            'ho_ten.max' => 'Họ tên không được vượt quá 191 ký tự.',
            'email.required' => 'Email không được để trống.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email này đã tồn tại trong hệ thống.',
            'email.max' => 'Email không được vượt quá 191 ký tự.',
            'mat_khau.required' => 'Mật khẩu không được để trống.',
            'mat_khau.min' => 'Mật khẩu phải có ít nhất 6 ký tự.',
            'mat_khau.max' => 'Mật khẩu không được vượt quá 191 ký tự.',
            'so_dien_thoai.max' => 'Số điện thoại không được vượt quá 20 ký tự.',
            'trang_thai.required' => 'Vui lòng chọn trạng thái.',
            'trang_thai.in' => 'Trạng thái người dùng không hợp lệ.',
        ]);

        $actor = $request->user();

        $user = DB::transaction(function () use ($validated, $actor, $request) {
            $userData = [
                'ho_ten' => $validated['ho_ten'],
                'email' => $validated['email'],
                'mat_khau' => Hash::make($validated['mat_khau']),
                'so_dien_thoai' => $validated['so_dien_thoai'] ?? null,
                'vai_tro_id' => $validated['vai_tro_id'] ?? null,
                'trang_thai' => $validated['trang_thai'],
                'da_xac_thuc' => !empty($validated['da_xac_thuc']),
                'ngay_xac_thuc' => !empty($validated['da_xac_thuc']) ? now() : null,
                'so_du' => 0,
            ];

            $user = User::create($userData);

            $this->adminAudit->record($actor, 'user.created', $user, $request, [
                'ho_ten' => $user->ho_ten,
                'email' => $user->email,
                'vai_tro_id' => $user->vai_tro_id,
            ]);

            return $user;
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Đã tạo tài khoản \"{$user->ho_ten}\" thành công và đồng bộ vào CSDL!",
                'user' => $user->load('vaiTro'),
            ]);
        }

        return redirect()->route('admin.nguoi-dung.index')->with('success', "Đã tạo người dùng \"{$user->ho_ten}\" thành công!");
    }

    public function edit(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::withTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $this->authorize('update', $user);

        return view('admin.nguoi-dung.edit', ['user' => $user, 'roles' => VaiTro::all()]);
    }

    public function update(CapNhatNguoiDungRequest $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::withTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        // Kiểm tra xung đột cập nhật đồng thời nhiều tab (Optimistic Locking)
        if ($conflict = $this->checkConcurrentUpdate($user, $request)) {
            if ($request->wantsJson()) {
                return $conflict;
            }
            return redirect()->back()->withInput()->with('error', $conflict->getData()->message);
        }

        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($id, $validated, $actor, $request) {
            $user = User::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            $user->load('vaiTro');
            $this->authorize('update', $user);

            $updateData = [
                'ho_ten' => $validated['ho_ten'],
                'email' => $validated['email'],
                'so_dien_thoai' => $validated['so_dien_thoai'] ?? null,
                'vai_tro_id' => $validated['vai_tro_id'] ?? null,
                'trang_thai' => $validated['trang_thai'],
                'da_xac_thuc' => $validated['da_xac_thuc'] ?? false,
            ];

            if (array_key_exists('gioi_tinh', $validated)) {
                $updateData['gioi_tinh'] = $validated['gioi_tinh'] ?: 'nam';
            }

            if (array_key_exists('ngay_sinh', $validated)) {
                $trimmedDob = is_string($validated['ngay_sinh']) ? trim($validated['ngay_sinh']) : '';
                if (preg_match('/^([0-9]{1,2})\/([0-9]{1,2})\/([0-9]{4})$/', $trimmedDob, $m)) {
                    $updateData['ngay_sinh'] = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
                } else {
                    $updateData['ngay_sinh'] = $trimmedDob ?: null;
                }
            }

            if (array_key_exists('dia_chi', $validated)) {
                $updateData['dia_chi'] = $validated['dia_chi'] ?: null;
            }

            if (array_key_exists('so_du', $validated) && $validated['so_du'] !== null && $validated['so_du'] !== '') {
                $updateData['so_du'] = (float) $validated['so_du'];
            }

            if ($request->hasFile('anh_dai_dien')) {
                $result = $this->uploadService->uploadAvatar(
                    $request->file('anh_dai_dien'),
                    $user->id,
                    $user->anh_dai_dien_key
                );
                $updateData['anh_dai_dien'] = $result['url'];
                $updateData['anh_dai_dien_key'] = $result['key'];
            }

            $removesActiveAdminAccess = $user->isAdmin()
                && ($updateData['vai_tro_id'] !== $user->vai_tro_id || $updateData['trang_thai'] !== 'hoat_dong');
            $this->ensureAdministrativeAccessRemains($actor, $user, $removesActiveAdminAccess);

            if ($updateData['da_xac_thuc'] && ! $user->da_xac_thuc) {
                $updateData['ngay_xac_thuc'] = now();
            } elseif (! $updateData['da_xac_thuc']) {
                $updateData['ngay_xac_thuc'] = null;
            }

            if (! empty($validated['mat_khau'])) {
                $updateData['mat_khau'] = Hash::make($validated['mat_khau']);
            }

            $user->update($updateData);

            $roleChanged = $user->wasChanged('vai_tro_id');
            $verificationChanged = $user->wasChanged('da_xac_thuc');

            $this->adminAudit->record($actor, 'user.updated', $user, $request, [
                'role_changed' => $roleChanged,
                'status_changed' => $user->wasChanged('trang_thai'),
                'verification_changed' => $verificationChanged,
                'password_changed' => array_key_exists('mat_khau', $updateData),
            ]);

            $user->clearPermissionCache();

            if ($roleChanged) {
                try {
                    $user->load('vaiTro');
                    $tenVaiTro = $user->vaiTro?->ten_hien_thi ?? ($user->vaiTro?->ten ?? 'Mới');
                    $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification(
                        'role_updated',
                        "Vai trò tài khoản của bạn đã được quản trị viên cập nhật thành '{$tenVaiTro}'.",
                        null,
                        $user->hasRole('chu_quan') ? route('chu-quan.quan.index') : route('tai-khoan.index')
                    ));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('User role update notification error: ' . $e->getMessage());
                }
            }

            if ($verificationChanged) {
                try {
                    $msg = $user->da_xac_thuc
                        ? 'Tài khoản của bạn đã được quản trị viên cấp Tick Xanh xác thực thành công.'
                        : 'Huy hiệu Tick Xanh xác thực tài khoản của bạn đã bị gỡ bỏ.';
                    $action = $user->da_xac_thuc ? 'verified' : 'verification_rejected';
                    $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification($action, $msg));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('User verification change notification error: ' . $e->getMessage());
                }
            }

            if ($user->wasChanged('trang_thai')) {
                try {
                    $statusLabels = [
                        'hoat_dong' => 'Đang hoạt động',
                        'tam_khoa' => 'Tạm khóa',
                        'khoa_vinh_vien' => 'Khóa vĩnh viễn',
                    ];
                    $tenTrangThai = $statusLabels[$user->trang_thai] ?? $user->trang_thai;
                    $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification(
                        'status_updated',
                        "Trạng thái tài khoản của bạn đã được quản trị viên cập nhật thành '{$tenTrangThai}'."
                    ));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('User status change notification error: ' . $e->getMessage());
                }
            }
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cập nhật thông tin người dùng thành công!',
                'redirect_to' => route('admin.nguoi-dung.index'),
            ]);
        }

        return redirect()->route('admin.nguoi-dung.index')->with('success', 'Cập nhật người dùng thành công!');
    }

    public function destroy(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $actor = $request->user();
        if ($actor && $actor->id === $user->id) {
            $msg = 'Bạn không thể tự xóa tài khoản của chính mình.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $deletedUserName = DB::transaction(function () use ($id, $actor, $request) {
            $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
            $userName = $user->ho_ten;
            $user->load('vaiTro');
            $this->authorize('delete', $user);
            $this->ensureAdministrativeAccessRemains($actor, $user, $user->isAdmin());

            $venueCount = 0;
            foreach ($user->quan as $quan) {
                $quan->update(['trang_thai' => 'bi_khoa']);
                $quan->delete();
                $venueCount++;
            }

            $user->delete();
            $this->adminAudit->record($actor, 'user.deleted', $user, $request, [
                'user_name' => $userName,
                'soft_deleted_venues' => $venueCount,
            ]);

            try {
                $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification(
                    'deleted',
                    'Tài khoản của bạn đã bị quản trị viên tạm khóa và các cơ sở liên quan đã được tạm ẩn.'
                ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('User deleted notification error: ' . $e->getMessage());
            }

            return $userName;
        });

        $message = "Người dùng '{$deletedUserName}' đã bị xóa.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'user_name' => $deletedUserName,
            ]);
        }

        return redirect()->route('admin.nguoi-dung.index')->with('success', $message);
    }

    public function restore(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::onlyTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $actor = $request->user();
        $restoredUserName = DB::transaction(function () use ($id, $actor, $request) {
            $user = User::onlyTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            $userName = $user->ho_ten;
            $this->authorize('restore', $user);
            $user->restore();

            $venueCount = 0;
            foreach ($user->quan()->onlyTrashed()->get() as $quan) {
                $quan->restore();
                $quan->update(['trang_thai' => 'da_duyet']);
                $venueCount++;
            }

            $this->adminAudit->record($actor, 'user.restored', $user, $request, [
                'user_name' => $userName,
                'restored_venues' => $venueCount,
            ]);

            try {
                $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification(
                    'restored',
                    'Tài khoản của bạn và các cơ sở liên quan đã được quản trị viên khôi phục thành công.'
                ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('User restored notification error: ' . $e->getMessage());
            }

            return $userName;
        });

        $message = "Đã khôi phục tài khoản '{$restoredUserName}' và các quán liên quan thành công.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'user_name' => $restoredUserName,
            ]);
        }

        return redirect()->route('admin.nguoi-dung.index')->with('success', $message);
    }

    public function forceDestroy(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::withTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $actor = $request->user();
        if ($actor && $actor->id === $user->id) {
            $msg = 'Bạn không thể tự xóa vĩnh viễn tài khoản của chính mình.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $deletedUserName = DB::transaction(function () use ($id, $actor, $request) {
            $user = User::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            $userName = $user->ho_ten;
            $user->load('vaiTro');
            $this->authorize('forceDelete', $user);
            $this->ensureAdministrativeAccessRemains($actor, $user, $user->isAdmin() && ! $user->trashed());

            $venueCount = 0;
            foreach ($user->quan()->withTrashed()->get() as $quan) {
                $quan->forceDelete();
                $venueCount++;
            }

            $this->adminAudit->record($actor, 'user.force_deleted', $user, $request, [
                'user_name' => $userName,
                'force_deleted_venues' => $venueCount,
            ]);
            $user->forceDelete();

            return $userName;
        });

        $message = "Người dùng '{$deletedUserName}' đã bị xóa.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'user_name' => $deletedUserName,
            ]);
        }

        return redirect()->route('admin.nguoi-dung.index')->with('success', $message);
    }

    public function toggleXacThuc(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::withTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $actor = $request->user();
        [$verified, $userName] = DB::transaction(function () use ($id, $actor, $request) {
            $user = User::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->authorize('update', $user);
            $user->da_xac_thuc = ! $user->da_xac_thuc;
            $user->ngay_xac_thuc = $user->da_xac_thuc ? now() : null;
            $user->save();

            $this->adminAudit->record($actor, 'user.verification_toggled', $user, $request, [
                'user_name' => $user->ho_ten,
                'verified' => $user->da_xac_thuc,
            ]);

            $user->clearPermissionCache();
            try {
                $msg = $user->da_xac_thuc
                    ? 'Tài khoản của bạn đã được cấp Tick Xanh xác thực thành công.'
                    : 'Huy hiệu Tick Xanh xác thực của bạn đã bị gỡ bỏ.';
                $action = $user->da_xac_thuc ? 'verified' : 'verification_rejected';
                $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification($action, $msg));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('User verification toggle notification error: ' . $e->getMessage());
            }

            return [$user->da_xac_thuc, $user->ho_ten];
        });

        $message = $verified 
            ? "Đã cấp Tick Xanh xác thực cho '{$userName}'." 
            : "Đã gỡ Tick Xanh xác thực của '{$userName}'.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'verified' => $verified,
                'user_name' => $userName,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function toggleKhoa(Request $request, string $id)
    {
        if (! $this->isValidId($id, 'uuid')) {
            return $this->invalidIdResponse($request, 'admin.nguoi-dung.index');
        }

        $user = User::withTrashed()->find($id);
        if (! $user) {
            return $this->recordNotFoundResponse($request, 'Người dùng', 'admin.nguoi-dung.index');
        }

        $actor = $request->user();
        $user = DB::transaction(function () use ($id, $actor, $request) {
            $user = User::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            $user->load('vaiTro');
            $this->authorize('update', $user);

            $isCurrentlyLocked = ($user->trang_thai === 'bi_khoa');
            $newStatus = $isCurrentlyLocked ? 'hoat_dong' : 'bi_khoa';

            // Không cho phép tự khóa tài khoản của chính mình hoặc khóa admin hoạt động cuối cùng
            $removesActiveAdminAccess = $user->isAdmin() && $newStatus === 'bi_khoa';
            $this->ensureAdministrativeAccessRemains($actor, $user, $removesActiveAdminAccess);

            $user->trang_thai = $newStatus;
            $user->save();

            // Nếu khóa tài khoản, lập tức xóa tất cả phiên đăng nhập trong bảng sessions để ngắt truy cập ngay
            if ($newStatus === 'bi_khoa') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            $action = $newStatus === 'bi_khoa' ? 'user.locked' : 'user.unlocked';
            $this->adminAudit->record($actor, $action, $user, $request, [
                'user_name' => $user->ho_ten,
                'trang_thai' => $newStatus,
            ]);
            $user->clearPermissionCache();

            try {
                $msg = $newStatus === 'bi_khoa'
                    ? 'Tài khoản của bạn đã bị quản trị viên khóa. Bạn sẽ không thể tiếp tục thực hiện các thao tác trên hệ thống.'
                    : 'Tài khoản của bạn đã được quản trị viên mở khóa. Bạn có thể đăng nhập và sử dụng bình thường.';
                $notifyAction = $newStatus === 'bi_khoa' ? 'locked' : 'unlocked';
                $user->notify(new \App\Notifications\UserRoleStatusUpdatedNotification($notifyAction, $msg));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('User lock/unlock toggle notification error: ' . $e->getMessage());
            }

            return $user;
        });

        $isLocked = ($user->trang_thai === 'bi_khoa');
        $message = $isLocked
            ? "Đã khóa tài khoản của '{$user->ho_ten}' thành công."
            : "Đã mở khóa tài khoản của '{$user->ho_ten}' thành công.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_locked' => $isLocked,
                'trang_thai' => $user->trang_thai,
                'user_name' => $user->ho_ten,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    private function ensureAdministrativeAccessRemains(User $actor, User $target, bool $removesActiveAdminAccess): void
    {
        if (! $removesActiveAdminAccess) {
            return;
        }

        if ($actor->is($target)) {
            throw ValidationException::withMessages([
                'trang_thai' => 'Không thể tự hạ quyền, khóa hoặc xóa tài khoản quản trị đang đăng nhập.',
            ]);
        }

        $activeAdminCount = User::query()
            ->where('vai_tro_id', $target->vai_tro_id)
            ->where('trang_thai', 'hoat_dong')
            ->lockForUpdate()
            ->count();

        if ($activeAdminCount <= 1) {
            throw ValidationException::withMessages([
                'vai_tro_id' => 'Không thể thay đổi, khóa hoặc xóa Admin đang hoạt động cuối cùng.',
            ]);
        }
    }
}
