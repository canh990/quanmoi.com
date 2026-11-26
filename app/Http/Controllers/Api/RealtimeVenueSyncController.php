<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Quan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RealtimeVenueSyncController extends Controller
{
    /**
     * Đồng bộ thời gian thực trạng thái Xóa và Sửa của các chi nhánh / quán ăn
     * Giúp giao diện web tự động xóa hoặc cập nhật tức thì khi database thay đổi mà không cần tải lại trang.
     */
    public function sync(Request $request): JsonResponse
    {
        // 1. Nhận danh sách ID các chi nhánh đang hiển thị trên giao diện web
        $rawIds = $request->input('ids', []);
        if (is_string($rawIds)) {
            $ids = array_filter(array_map('trim', explode(',', $rawIds)));
        } elseif (is_array($rawIds)) {
            $ids = array_filter($rawIds);
        } else {
            $ids = [];
        }

        // Nhận slug hoặc venue_id của chi nhánh hiện tại (nếu đang ở trang chi tiết)
        $currentSlug = $request->input('slug');
        $currentVenueId = $request->input('venue_id') ?? $request->input('single_id');
        $nameFilter = $request->input('name_filter'); // ví dụ: "TrucAnh"

        $deletedIds = [];
        $updatedVenues = [];
        $currentVenueStatus = null;

        // 2. Kiểm tra chi nhánh hiện tại nếu đang mở trang chi tiết
        if ($currentVenueId || $currentSlug) {
            $query = Quan::withTrashed();
            if ($currentVenueId) {
                $query->where('id', $currentVenueId);
            } else {
                $query->where('slug', $currentSlug);
            }
            $currentVenue = $query->first();

            if (!$currentVenue || $currentVenue->ngay_xoa !== null || $currentVenue->trang_thai === 'bi_khoa') {
                $currentVenueStatus = [
                    'exists' => false,
                    'deleted' => true,
                    'id' => $currentVenueId ?: ($currentVenue ? (string)$currentVenue->id : null),
                    'slug' => $currentSlug ?: ($currentVenue ? (string)$currentVenue->slug : null),
                    'message' => 'Cơ sở/chi nhánh này vừa bị xóa hoặc gỡ bỏ khỏi cơ sở dữ liệu.'
                ];
            } else {
                $currentVenueStatus = [
                    'exists' => true,
                    'deleted' => false,
                    'data' => $this->formatVenueData($currentVenue)
                ];
            }
        }

        // 3. Kiểm tra danh sách các chi nhánh đang hiển thị
        if (!empty($ids)) {
            // Lấy tất cả bản ghi từ database (bao gồm cả các bản ghi đã xóa mềm withTrashed)
            $venuesInDb = Quan::withTrashed()
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            foreach ($ids as $id) {
                if (!isset($venuesInDb[$id])) {
                    // Bản ghi đã bị xóa vĩnh viễn (hard-deleted khỏi MySQL)
                    $deletedIds[] = (string) $id;
                } else {
                    $venue = $venuesInDb[$id];
                    // Nếu đã bị xóa mềm (ngay_xoa IS NOT NULL) hoặc trạng thái bị khóa
                    if ($venue->ngay_xoa !== null || $venue->trang_thai === 'bi_khoa') {
                        $deletedIds[] = (string) $id;
                    } else {
                        // Chi nhánh còn tồn tại -> gửi dữ liệu chuẩn hóa để cập nhật nếu có sửa đổi
                        $updatedVenues[] = $this->formatVenueData($venue);
                    }
                }
            }
        }

        // 4. Lấy thêm các chi nhánh mới được thêm vào DB (hỗ trợ trang Quản lý cửa hàng của chủ quán)
        $newVenues = [];
        $user = Auth::user();
        if ($user && $request->boolean('include_owner_venues')) {
            $ownerVenues = $user->quan()
                ->whereNull('ngay_xoa')
                ->where('trang_thai', '!=', 'bi_khoa')
                ->when($nameFilter, function ($q) use ($nameFilter) {
                    $q->where('ten_quan', 'LIKE', '%' . $nameFilter . '%');
                })
                ->get();

            foreach ($ownerVenues as $ov) {
                if (!in_array((string) $ov->id, $ids)) {
                    $newVenues[] = $this->formatVenueData($ov);
                }
            }
        }

        return response()->json([
            'success' => true,
            'deleted_ids' => array_values(array_unique($deletedIds)),
            'updated_venues' => $updatedVenues,
            'new_venues' => $newVenues,
            'current_venue_status' => $currentVenueStatus,
            'server_time' => now()->toISOString(),
        ]);
    }

    /**
     * Chuẩn hóa dữ liệu chi nhánh trả về cho frontend
     */
    private function formatVenueData(Quan $venue): array
    {
        $giaNho = (float) $venue->gia_nho_nhat;
        $giaLon = (float) $venue->gia_lon_nhat;
        $giaFormatted = number_format($giaNho, 0, ',', '.') . 'đ - ' . number_format($giaLon, 0, ',', '.') . 'đ';
        
        $parts = array_filter([
            $venue->dia_chi_chi_tiet,
            $venue->ten_phuong_xa,
            $venue->ten_quan_huyen,
            $venue->ten_tinh_thanh
        ]);
        $fullAddress = !empty($parts) ? implode(', ', $parts) : ($venue->dia_chi_chi_tiet ?: 'Chưa cập nhật địa chỉ');

        $tenLoaiHinh = str_replace('_', ' ', \Illuminate\Support\Str::title($venue->loai_hinh_kinh_doanh ?? 'Quán ăn'));

        return [
            'id' => (string) $venue->id,
            'ten_quan' => (string) $venue->ten_quan,
            'slug' => (string) $venue->slug,
            'mo_ta' => (string) ($venue->mo_ta ?: ''),
            'dia_chi_chi_tiet' => (string) ($venue->dia_chi_chi_tiet ?: ''),
            'ten_phuong_xa' => (string) ($venue->ten_phuong_xa ?: ''),
            'ten_quan_huyen' => (string) ($venue->ten_quan_huyen ?: ''),
            'ten_tinh_thanh' => (string) ($venue->ten_tinh_thanh ?: ''),
            'dia_chi_day_du' => $fullAddress,
            'so_dien_thoai' => (string) ($venue->so_dien_thoai ?: ''),
            'email' => (string) ($venue->email ?: ''),
            'gio_mo_cua' => (string) ($venue->gio_mo_cua ?: '08:00'),
            'gio_dong_cua' => (string) ($venue->gio_dong_cua ?: '22:00'),
            'gio_hoat_dong' => ($venue->gio_mo_cua ?: '08:00') . ' - ' . ($venue->gio_dong_cua ?: '22:00'),
            'gia_nho_nhat' => $giaNho,
            'gia_lon_nhat' => $giaLon,
            'gia_formatted' => $giaFormatted,
            'trang_thai' => (string) $venue->trang_thai,
            'trang_thai_label' => $venue->trang_thai === 'da_duyet' ? 'Đã duyệt' : ($venue->trang_thai === 'bi_khoa' ? 'Từ chối / Khóa' : 'Chờ duyệt'),
            'loai_hinh_kinh_doanh' => $tenLoaiHinh,
            'anh_bia_url' => (string) ($venue->anh_bia_url ?: 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=900&q=80'),
            'tiktok_url' => (string) ($venue->tiktok_url ?: ''),
            'shopeefood_url' => (string) ($venue->shopeefood_url ?: ''),
            'luot_xem' => (int) ($venue->luot_xem ?? 0),
            'luot_xem_formatted' => number_format((int) ($venue->luot_xem ?? 0), 0, ',', '.'),
            'is_noi_bat' => (bool) $venue->is_noi_bat,
            'is_xac_thuc' => (bool) $venue->is_xac_thuc,
            'updated_at' => $venue->updated_at ? $venue->updated_at->toISOString() : null,
            'updated_at_timestamp' => $venue->updated_at ? $venue->updated_at->timestamp : 0,
        ];
    }
}
