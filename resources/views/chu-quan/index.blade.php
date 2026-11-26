@extends('layouts.app')

@section('title', 'Quản lý cửa hàng | Quán Mới')

@section('content')
<main class="pt-6 pb-20 max-w-7xl mx-auto px-4 md:px-8 flex-grow">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-8">
        <div>
            <span class="inline-flex items-center gap-2 bg-primary/10 text-primary px-3 py-1 rounded-full text-xs font-bold">Chủ quán workspace</span>
            <h1 class="text-3xl md:text-4xl font-black text-on-surface mt-3">Quản lý cửa hàng của bạn</h1>
            <p class="text-gray-500 mt-2">Xem tất cả quán đã đăng và mở nhanh trang quản lý chi tiết của từng quán.</p>
        </div>
        <a href="{{ route('chu-quan.dang-quan') }}" class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-primary text-white font-bold shadow-sm hover:bg-primary/90 transition-all">
            <span class="material-symbols-outlined">add_location_alt</span>
            Đăng thêm quán mới
        </a>
    </div>

    <div id="owner-quan-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
        @forelse ($quanList as $quan)
            <article id="owner-quan-card-{{ $quan->id }}" class="bg-white rounded-[28px] border border-gray-100 shadow-sm overflow-hidden flex flex-col h-full transition-all duration-300">
                <img src="{{ $quan->anh_bia_url ?: 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=900&q=80' }}" alt="{{ $quan->ten_quan }}" class="w-full h-52 object-cover">
                <div class="p-5 flex-1 flex flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <h2 class="text-xl font-black text-on-surface break-words [overflow-wrap:anywhere]">{{ $quan->ten_quan }}</h2>
                            <p class="text-sm text-gray-500 mt-1 break-words [overflow-wrap:anywhere]">{{ $quan->ten_quan_huyen }}, {{ $quan->ten_tinh_thanh }}</p>
                        </div>
                        <span id="owner-quan-badge-{{ $quan->id }}" class="whitespace-nowrap flex-shrink-0 px-3 py-1 rounded-full text-xs font-bold {{ $quan->trang_thai === 'da_duyet' ? 'bg-emerald-100 text-emerald-700' : ($quan->trang_thai === 'bi_khoa' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">
                            {{ $quan->trang_thai === 'da_duyet' ? 'Đã duyệt' : ($quan->trang_thai === 'bi_khoa' ? 'Từ chối / Khóa' : 'Chờ duyệt') }}
                        </span>
                    </div>

                    <div id="owner-quan-note-{{ $quan->id }}"></div>

                    <p class="text-sm text-gray-500 mt-4 break-words [overflow-wrap:anywhere]">{{ $quan->mo_ta ?: 'Cập nhật mô tả để cửa hàng nổi bật hơn trên hệ thống.' }}</p>

                    <div class="mt-auto pt-4 flex flex-col gap-4">
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-500">{{ $quan->gio_mo_cua }} - {{ $quan->gio_dong_cua }}</span>
                            <span class="font-bold text-primary">{{ number_format($quan->gia_nho_nhat, 0, ',', '.') }}đ - {{ number_format($quan->gia_lon_nhat, 0, ',', '.') }}đ</span>
                        </div>

                        <a href="{{ route('chu-quan.quan.show', ['slug' => $quan->slug]) }}" class="w-full h-11 rounded-2xl bg-primary text-white font-bold text-sm flex items-center justify-center gap-2 hover:bg-primary/90 transition-all shadow-sm">
                            <span class="material-symbols-outlined text-[18px]">storefront</span>
                            Quản lý cửa hàng
                        </a>
                    </div>
                </div>
            </article>
        @empty
            <div class="md:col-span-2 xl:col-span-3 rounded-[28px] border border-dashed border-gray-200 bg-white p-10 text-center">
                <h2 class="text-2xl font-black text-on-surface">Bạn chưa có cửa hàng nào</h2>
                <p class="text-gray-500 mt-2">Đăng quán đầu tiên để bắt đầu sử dụng khu quản lý cửa hàng.</p>
                <a href="{{ route('chu-quan.dang-quan') }}" class="inline-flex items-center gap-2 mt-5 px-5 py-3 rounded-2xl bg-primary text-white font-bold shadow-sm hover:bg-primary/90 transition-all">
                    <span class="material-symbols-outlined">add_location_alt</span>
                    Đăng quán ngay
                </a>
            </div>
        @endforelse
    </div>
</main>

<script>
    // Realtime synchronization for Venue Owner workspace
    const venueSyncChannel = (typeof window.BroadcastChannel !== 'undefined') ? new BroadcastChannel('quanmoi_venue_sync') : null;

    function applyApprovedStatusToCard(quanId, venueName = '') {
        const card = document.getElementById(`owner-quan-card-${quanId}`);
        const badge = document.getElementById(`owner-quan-badge-${quanId}`);
        const noteBox = document.getElementById(`owner-quan-note-${quanId}`);

        if (card) {
            card.classList.remove('ring-amber-400', 'ring-rose-500');
            card.classList.add('ring-4', 'ring-emerald-400', 'shadow-xl');
            setTimeout(() => card.classList.remove('ring-4', 'ring-emerald-400', 'shadow-xl'), 4000);
        }

        if (badge) {
            badge.className = 'whitespace-nowrap flex-shrink-0 px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700 transition-all';
            badge.textContent = 'Đã duyệt';
        }

        if (noteBox) {
            noteBox.innerHTML = '';
        }

        const displayName = venueName || card?.querySelector('h2')?.textContent?.trim() || 'Cửa hàng';
        if (window.showToast) {
            window.showToast({
                title: 'Đã được duyệt!',
                message: `Chúc mừng! Cơ sở "${displayName}" đã được Ban quản trị phê duyệt thành công.`,
                type: 'success'
            });
        }
    }

    // Lắng nghe BroadcastChannel (khi admin duyệt từ tab khác hoặc cửa sổ khác)
    if (venueSyncChannel) {
        venueSyncChannel.onmessage = function(ev) {
            const data = ev.data;
            if (!data) return;

            if (data.action === 'approved' || data.status === 'da_duyet') {
                if (data.quan_id) {
                    applyApprovedStatusToCard(data.quan_id, data.title);
                }
            } else if (['rejected', 'deleted', 'force_deleted', 'khong_duyet'].includes(data.action) || ['bi_khoa', 'tu_choi'].includes(data.status)) {
                if (data.quan_id) {
                    const card = document.getElementById(`owner-quan-card-${data.quan_id}`);
                    if (card) {
                        card.style.transition = 'all 0.45s ease';
                        card.style.transform = 'scale(0.85) translateY(20px)';
                        card.style.opacity = '0';
                        setTimeout(() => card.remove(), 450);
                    }
                }
            }
        };
    }

    // Realtime notification event (từ Notification polling)
    window.addEventListener('quanmoi:quan-status-updated', function(e) {
        const notif = e.detail;
        if (!notif || !notif.quan_id) return;

        const quanId = notif.quan_id;
        const card = document.getElementById(`owner-quan-card-${quanId}`);
        const badge = document.getElementById(`owner-quan-badge-${quanId}`);
        const noteBox = document.getElementById(`owner-quan-note-${quanId}`);

        // Check if restaurant is rejected or deleted by admin
        const isRejectedOrDeleted = ['rejected', 'deleted', 'force_deleted', 'khong_duyet'].includes(notif.action) ||
                                    ['bi_khoa', 'tu_choi'].includes(notif.status);

        if (isRejectedOrDeleted) {
            if (card) {
                card.classList.remove('ring-primary');
                card.classList.add('ring-2', 'ring-rose-500', 'shadow-xl');

                setTimeout(() => {
                    card.style.transition = 'all 0.45s cubic-bezier(0.4, 0, 0.2, 1)';
                    card.style.transform = 'scale(0.85) translateY(20px)';
                    card.style.opacity = '0';

                    setTimeout(() => {
                        card.remove();

                        // If all cards removed, display empty state
                        const grid = document.getElementById('owner-quan-grid');
                        const remainingCards = grid ? grid.querySelectorAll('article') : [];
                        if (grid && remainingCards.length === 0) {
                            grid.innerHTML = `
                                <div class="md:col-span-2 xl:col-span-3 rounded-[28px] border border-dashed border-gray-200 bg-white p-10 text-center animate-fade-in">
                                    <div class="w-16 h-16 rounded-full bg-rose-50 text-rose-500 mx-auto flex items-center justify-center mb-4">
                                        <span class="material-symbols-outlined text-3xl">storefront</span>
                                    </div>
                                    <h2 class="text-2xl font-black text-on-surface">Bạn chưa có cửa hàng nào</h2>
                                    <p class="text-gray-500 mt-2">Cơ sở ẩm thực đã được cập nhật bởi Ban quản trị.</p>
                                    <a href="{{ route('chu-quan.dang-quan') }}" class="inline-flex items-center gap-2 mt-5 px-5 py-3 rounded-2xl bg-primary text-white font-bold shadow-sm hover:bg-primary/90 transition-all">
                                        <span class="material-symbols-outlined">add_location_alt</span>
                                        Đăng quán ngay
                                    </a>
                                </div>
                            `;
                        }
                    }, 450);
                }, 200);
            }
            return;
        }

        if (notif.action === 'approved' || notif.status === 'da_duyet') {
            applyApprovedStatusToCard(quanId, notif.title);
            return;
        }

        if (card) {
            card.classList.add('ring-2', 'ring-primary', 'shadow-lg');
            setTimeout(() => card.classList.remove('ring-2', 'ring-primary', 'shadow-lg'), 5000);

            if (noteBox && notif.note) {
                noteBox.innerHTML = `
                    <div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2">
                        <span class="material-symbols-outlined text-[16px] text-amber-600 shrink-0 mt-0.5">feedback</span>
                        <div class="flex-1 min-w-0">
                            <span class="font-bold text-[11px] block">Ghi chú từ Ban quản trị:</span>
                            <p class="mt-0.5">${notif.note}</p>
                        </div>
                    </div>
                `;
            }
        }
    });

    // Background sync polling: Tự động cập nhật huy hiệu "Đã duyệt" hoặc loại bỏ quán bị xóa mà KHÔNG CẦN LOAD TRANG
    let isPollingSync = false;
    setInterval(() => {
        if (isPollingSync) return;
        isPollingSync = true;

        fetch(window.location.href, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newCards = doc.querySelectorAll('#owner-quan-grid > article');
            const currentCards = document.querySelectorAll('#owner-quan-grid > article');

            const newIds = Array.from(newCards).map(el => el.id);

            // 1. Kiểm tra các quán đã bị xóa
            currentCards.forEach(c => {
                if (!newIds.includes(c.id)) {
                    c.style.transition = 'all 0.4s ease-out';
                    c.style.transform = 'scale(0.85) translateY(15px)';
                    c.style.opacity = '0';
                    setTimeout(() => {
                        c.remove();
                        const remaining = document.querySelectorAll('#owner-quan-grid > article');
                        if (remaining.length === 0) {
                            const grid = document.getElementById('owner-quan-grid');
                            const emptyHtml = doc.querySelector('#owner-quan-grid > div');
                            if (grid && emptyHtml) {
                                grid.innerHTML = emptyHtml.outerHTML;
                            }
                        }
                    }, 400);
                } else {
                    // 2. Kiểm tra thay đổi trạng thái DUYỆT CỬA HÀNG (Chờ duyệt -> Đã duyệt)
                    const newCard = doc.getElementById(c.id);
                    if (newCard) {
                        const newBadge = newCard.querySelector('[id^="owner-quan-badge-"]');
                        const curBadge = c.querySelector('[id^="owner-quan-badge-"]');
                        if (newBadge && curBadge && newBadge.textContent.trim() !== curBadge.textContent.trim()) {
                            const wasPending = curBadge.textContent.trim().includes('Chờ');
                            const isNowApproved = newBadge.textContent.trim().includes('Đã duyệt');

                            curBadge.className = newBadge.className;
                            curBadge.textContent = newBadge.textContent;

                            if (wasPending && isNowApproved) {
                                c.classList.remove('ring-amber-400', 'ring-rose-500');
                                c.classList.add('ring-4', 'ring-emerald-400', 'shadow-xl');
                                setTimeout(() => c.classList.remove('ring-4', 'ring-emerald-400', 'shadow-xl'), 4000);

                                const venueTitle = c.querySelector('h2')?.textContent?.trim() || 'Cửa hàng';
                                if (window.showToast) {
                                    window.showToast({
                                        title: 'Đã được duyệt!',
                                        message: `Chúc mừng! Cơ sở "${venueTitle}" đã được Ban quản trị phê duyệt.`,
                                        type: 'success'
                                    });
                                }
                            }
                        }
                    }
                }
            });

            // 3. Nếu có quán mới được thêm vào danh sách
            if (newCards.length > currentCards.length && currentCards.length === 0) {
                const grid = document.getElementById('owner-quan-grid');
                const newGrid = doc.getElementById('owner-quan-grid');
                if (grid && newGrid) {
                    grid.innerHTML = newGrid.innerHTML;
                }
            }
        })
        .catch(() => {})
        .finally(() => {
            isPollingSync = false;
        });
    }, 2500);
</script>
@endsection
