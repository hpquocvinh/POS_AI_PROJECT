// public/js/order-manage.js - Xử lý tương tác trang Quản Lý Đơn Hàng

const OM_API = String(document.querySelector('meta[name="smart-base-url"]')?.content || (typeof OM_BASE_URL !== 'undefined' ? OM_BASE_URL : '')).replace(/\/+$/, '');
const OM_EFFECTIVE_ROLE = String(document.querySelector('meta[name="smart-user-role"]')?.content || (typeof OM_USER_ROLE !== 'undefined' ? OM_USER_ROLE : '')).toLowerCase();
const OM_CAN_MANAGE = ['admin','manager'].includes(OM_EFFECTIVE_ROLE);
let activeDatePreset  = 'today';
let currentPage       = 1;
let activeReceiptData = null;

let orderDetailModal = null;
let cancelOrderModal = null;
let omToastInstance  = null;

document.addEventListener('DOMContentLoaded', () => {
    orderDetailModal = new bootstrap.Modal(document.getElementById('orderDetailModal'));
    cancelOrderModal = new bootstrap.Modal(document.getElementById('cancelOrderModal'));
    omToastInstance  = new bootstrap.Toast(document.getElementById('omToast'), { delay: 3200 });

    // Bắt sự kiện chuyển nút chọn nhanh khoảng thời gian
    document.querySelectorAll('#om-date-pills .om-date-pill').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#om-date-pills .om-date-pill').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activeDatePreset = btn.dataset.preset;
            document.getElementById('om-date-from').value = '';
            document.getElementById('om-date-to').value   = '';
            resetAndLoadOrders();
        });
    });

    // Tìm kiếm có độ trễ 300ms để tránh gửi request liên tục khi đang gõ
    let searchTimer = null;
    document.getElementById('om-search-input').addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(resetAndLoadOrders, 300);
    });

    loadOrders(1);

    // Chỉ tải dữ liệu phụ khi người dùng mở tab tương ứng, tránh kéo dài trang và gọi API thừa.
    document.getElementById('om-tab-cancel')?.addEventListener('shown.bs.tab', () => { loadCancelRequests(); loadCancelledOrders(); });
    document.getElementById('om-tab-reservations')?.addEventListener('shown.bs.tab', () => { loadOrderReservations(); loadReservationCancelRequests(); });
    const requestedTab = {cancel:'om-tab-cancel', reservations:'om-tab-reservations'}[new URLSearchParams(location.search).get('tab')];
    if (requestedTab) bootstrap.Tab.getOrCreateInstance(document.getElementById(requestedTab)).show();
});

// Hiển thị thông báo Toast góc phải màn hình
function showOmToast(message, type = 'success') {
    const toastEl = document.getElementById('omToast');
    const msgEl   = document.getElementById('omToastMsg');
    toastEl.className = `toast align-items-center border-0 shadow-lg rounded-3 text-white ${type === 'error' ? 'bg-danger' : 'bg-dark'}`;
    msgEl.innerHTML   = `<i class="fa-solid ${type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check text-success'} me-2"></i>${escapeHtml(message)}`;
    omToastInstance.show();
}

function onCustomDateChange() {
    document.querySelectorAll('#om-date-pills .om-date-pill').forEach(b => b.classList.remove('active'));
    activeDatePreset = 'CUSTOM';
    resetAndLoadOrders();
}

function resetAndLoadOrders() {
    loadOrders(1);
}

// Tải danh sách đơn hàng và cập nhật 4 thẻ KPI
function loadOrders(page = 1) {
    currentPage = page;
    const params = new URLSearchParams({
        page:        page,
        keyword:     document.getElementById('om-search-input').value.trim(),
        date_preset: activeDatePreset,
        date_from:   document.getElementById('om-date-from').value,
        date_to:     document.getElementById('om-date-to').value,
        channel:     document.getElementById('om-filter-channel').value,
        status:      document.getElementById('om-filter-status').value,
        payment:     document.getElementById('om-filter-payment').value
    });

    fetch(`${OM_API}/orderManage/getOrders?${params.toString()}`, {headers: {'Accept': 'application/json'}})
        .then(async r => {
            const res = await r.json();
            if (!r.ok || !res.success) throw new Error(res.message || `Máy chủ trả về lỗi HTTP ${r.status}`);
            return res;
        })
        .then(res => {

            // Cập nhật số liệu 4 thẻ KPI
            const kpi = res.kpi || {};
            document.getElementById('kpi-completed-orders').innerText = Number(kpi.completed_orders || 0).toLocaleString('vi-VN');
            document.getElementById('kpi-net-revenue').innerText      = Number(kpi.net_revenue || 0).toLocaleString('vi-VN') + ' đ';
            document.getElementById('kpi-aov-value').innerText        = Number(kpi.aov || 0).toLocaleString('vi-VN') + ' đ';
            document.getElementById('kpi-cancelled-orders').innerText = Number(kpi.cancelled_orders || 0).toLocaleString('vi-VN');
            document.getElementById('kpi-cancel-rate').innerText      = `(${kpi.cancel_rate || 0}%)`;

            renderOrdersTable(res.orders || []);
            renderPagination(res.current_page, res.total_pages, res.total_records);
        })
        .catch(err => {
            console.error('Lỗi tải đơn hàng:', err);
            const tbody = document.getElementById('om-orders-tbody');
            if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml('Không thể tải danh sách đơn hàng. Vui lòng thử lại.')}</td></tr>`;
            showOmToast('Không thể tải danh sách đơn hàng. Vui lòng thử lại.', 'error');
        });
}

// Đổ dữ liệu đơn hàng ra bảng
function renderOrdersTable(list) {
    const tbody = document.getElementById('om-orders-tbody');
    if (!list.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-5 text-muted">Không tìm thấy giao dịch nào phù hợp với điều kiện lọc hiện tại.</td></tr>`;
        return;
    }

    const channelMap = {
        dine_in:  { icon: 'fa-utensils',     label: 'Tại chỗ' },
        takeaway: { icon: 'fa-bag-shopping', label: 'Mang về' },
        grab:     { icon: 'fa-motorcycle',   label: 'GrabFood' },
        shopee:   { icon: 'fa-burger',       label: 'ShopeeFood' }
    };

    tbody.innerHTML = list.map(o => {
        const type   = o.order_type || 'dine_in';
        const chInfo = channelMap[type] || { icon: 'fa-receipt', label: type };
        const placeLabel = (type === 'dine_in' && o.table_name) ? o.table_name : chInfo.label;

        // Định dạng badge phương thức thanh toán
        const pm = String(o.payment_method || 'cash').toLowerCase();
        let pmBadge = `<span class="badge bg-success-subtle text-success border border-success-subtle">Tiền mặt</span>`;
        if (['banking', 'bank', 'qr'].includes(pm)) {
            pmBadge = `<span class="badge bg-info-subtle text-info border border-info-subtle">Chuyển khoản</span>`;
        } else if (pm==='app' || ['grab', 'shopee'].includes(type)) {
            pmBadge = `<span class="badge bg-warning-subtle text-dark border border-warning-subtle">Ứng dụng giao hàng</span>`;
        }

        if(pm==='card') pmBadge='<span class="badge bg-secondary-subtle text-dark">Thẻ (lịch sử)</span>';
        // Định dạng badge trạng thái đơn
        const st = o.order_status || 'completed';
        let stBadge = `<span class="badge bg-success-subtle text-success rounded-pill px-2.5">Hoàn thành</span>`;
        if (st === 'cancelled' || st === 'refunded') {
            stBadge = `<span class="badge bg-danger-subtle text-danger rounded-pill px-2.5">${st==='refunded'?'Đã hoàn tiền':'Đã hủy'}</span>`;
        } else if (['pending', 'preparing', 'serving'].includes(st)) {
            stBadge = `<span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-2.5">Đang phục vụ</span>`;
        }

        const staffName = o.cashier_name || o.cashier_code || '—';
        const custLine  = o.customer_name
            ? `<small class="text-muted d-block"><i class="fa-solid fa-user-check text-primary me-1" style="font-size:10px;"></i>${escapeHtml(o.customer_name)}</small>`
            : '';

        // Tính và hiển thị Doanh thu ròng (Thực thu) nếu đơn có chiết khấu hoa hồng sàn (Grab/Shopee)
        const finalAmt   = Number(o.final_amount || 0);
        const commRate   = Number(o.commission_rate || 0);
        const netAmt     = (o.net_amount !== null && o.net_amount !== undefined && o.net_amount !== '')
            ? Number(o.net_amount)
            : Math.round(finalAmt * (1 - commRate / 100));

        const netRevLine = (commRate > 0 || (netAmt > 0 && netAmt < finalAmt))
            ? `<small class="text-success fw-semibold d-block">Thực thu: ${Math.round(netAmt).toLocaleString('vi-VN')} đ${commRate > 0 ? ` (-${commRate}%)` : ''}</small>`
            : '';

        // Admin/Manager hủy trực tiếp; Cashier gửi yêu cầu để cấp quản lý duyệt
        // Nút hủy đơn dùng data-attribute để tránh lỗi ký tự đặc biệt trên mã đơn cũ
        const cancelBtn = (['admin', 'manager', 'cashier'].includes(OM_EFFECTIVE_ROLE) && !['cancelled', 'refunded'].includes(st))
            ? `<button type="button" class="btn btn-sm btn-outline-danger rounded-3 ms-1" title="Hủy đơn / Hoàn tiền"
                       data-order-id="${o.id}" data-order-code="${escapeHtml(o.order_code)}"
                       onclick="openCancelOrderModalFromBtn(this)">
                   <i class="fa-solid fa-ban"></i>
               </button>`
            : '';
        return `
            <tr class="${st === 'cancelled' ? 'om-row-cancelled' : ''}">
                <td>
                    <div class="fw-bold text-primary">${escapeHtml(o.order_code)}</div>
                    ${o.app_order_code ? `<small class="text-muted d-block">Mã sàn: #${escapeHtml(o.app_order_code)}</small>` : ''}
                </td>
                <td>
                    <div class="fw-semibold text-dark">${formatDateTime(o.created_at)}</div>
                    <small class="text-muted">${Number(o.total_items || 0)} món</small>
                </td>
                <td>
                    <span class="om-channel-pill om-ch-${escapeHtml(type)}">
                        <i class="fa-solid ${chInfo.icon}"></i> ${escapeHtml(placeLabel)}
                    </span>
                </td>
                <td>
                    <div class="fw-medium text-dark">${escapeHtml(staffName)}</div>
                    ${custLine}
                </td>
                <td class="text-end">
                    <div class="fw-bold text-dark">${finalAmt.toLocaleString('vi-VN')} đ</div>
                    ${netRevLine}
                    ${Number(o.discount || 0) > 0 ? `<small class="text-danger d-block">Giảm ${Number(o.discount).toLocaleString('vi-VN')} đ</small>` : ''}
                </td>
                <td class="text-center">${pmBadge}</td>
                <td class="text-center">${stBadge}</td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-3" title="Xem chi tiết hóa đơn" onclick="openOrderDetail(${o.id}, false)">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-light border rounded-3 ms-1" title="In lại hóa đơn" onclick="openOrderDetail(${o.id}, true)">
                        <i class="fa-solid fa-print text-dark"></i>
                    </button>
                    ${cancelBtn}
                </td>
            </tr>
        `;
    }).join('');
}

// Vẽ thanh phân trang
function renderPagination(current, totalPages, totalRecords) {
    document.getElementById('om-pagination-info').innerHTML =
        `Trang <strong>${current}</strong> / <strong>${totalPages}</strong> (Tổng cộng <strong>${Number(totalRecords).toLocaleString('vi-VN')}</strong> hóa đơn)`;

    const ul = document.getElementById('om-pagination-list');
    if (totalPages <= 1) {
        ul.innerHTML = '';
        return;
    }

    let html = `
        <li class="page-item ${current <= 1 ? 'disabled' : ''}">
            <button class="page-link" onclick="loadOrders(${current - 1})">&laquo;</button>
        </li>
    `;

    for (let p = 1; p <= totalPages; p++) {
        if (p === 1 || p === totalPages || Math.abs(p - current) <= 2) {
            html += `
                <li class="page-item ${p === current ? 'active' : ''}">
                    <button class="page-link" onclick="loadOrders(${p})">${p}</button>
                </li>
            `;
        } else if (p === 2 || p === totalPages - 1) {
            html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
        }
    }

    html += `
        <li class="page-item ${current >= totalPages ? 'disabled' : ''}">
            <button class="page-link" onclick="loadOrders(${current + 1})">&raquo;</button>
        </li>
    `;
    ul.innerHTML = html;
}

// Mở Modal xem chi tiết đơn hàng (Nếu autoPrint = true thì tự kích hoạt hộp thoại in ngay sau khi tải xong)
function openOrderDetail(orderId, autoPrint = false) {
    fetch(`${OM_API}/orderManage/getOrderDetail?id=${orderId}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.order) {
                showOmToast(res.message || 'Không thể tải chi tiết hóa đơn.', 'error');
                return;
            }

            const o = res.order;
            activeReceiptData = o;

            document.getElementById('md-order-code').innerText     = o.order_code;
            document.getElementById('md-order-subtitle').innerText = `Thu ngân: ${o.cashier_name || o.cashier_code || 'NV01'} • Ca: ${o.shift_name || 'Mặc định'}`;
            document.getElementById('md-created-at').innerText     = formatDateTime(o.created_at);

            const channelMap = { dine_in: 'Tại chỗ', takeaway: 'Mang về', grab: 'GrabFood', shopee: 'ShopeeFood' };
            const placeText = (o.order_type === 'dine_in' && o.table_name)
                ? `Tại chỗ (${o.table_name})`
                : (channelMap[o.order_type] || o.order_type);
            document.getElementById('md-channel-place').innerText = placeText;

            document.getElementById('md-customer-info').innerText = o.customer_name
                ? `${o.customer_name} (${o.customer_phone})`
                : 'Khách vãng lai';
            document.getElementById('md-points-earned').innerText = `+${Number(o.points_earned || 0)} điểm`;

            // Đổ danh sách món đã gọi
            const items = o.items || [];
            const totalQty = items.reduce((sum, it) => sum + Number(it.quantity || 0), 0);
            document.getElementById('md-total-qty').innerText = `${totalQty} món`;

            document.getElementById('md-items-tbody').innerHTML = items.map(it => {
                const optTags = [];
                if (it.size) optTags.push(`Size ${it.size}`);
                if (it.sugar) optTags.push(`${it.sugar} đường`);
                if (it.ice) optTags.push(`${it.ice} đá`);
                if (Array.isArray(it.toppings) && it.toppings.length) {
                    optTags.push('Topping: ' + it.toppings.map(t => t.name || t).join(', '));
                }
                const optLine  = optTags.length ? `<div class="text-muted small">${escapeHtml(optTags.join(' • '))}</div>` : '';
                const noteLine = it.item_note ? `<div class="text-primary small fst-italic">Ghi chú: ${escapeHtml(it.item_note)}</div>` : '';

                return `
                    <tr>
                        <td>
                            <div class="fw-semibold text-dark">${escapeHtml(it.product_name)}</div>
                            ${optLine}
                            ${noteLine}
                        </td>
                        <td class="text-center fw-bold">x${it.quantity}</td>
                        <td class="text-end text-muted">${Number(it.unit_price).toLocaleString('vi-VN')} đ</td>
                        <td class="text-end fw-bold text-dark">${Number(it.subtotal).toLocaleString('vi-VN')} đ</td>
                    </tr>
                `;
            }).join('');

            // Đổ chi tiết tính tiền
            const vatPct = Number(o.vat_percent ?? 7);
            const subTotal = Number(o.total_amount || 0);
            const discount = Number(o.discount || 0);
            const finalAmt = Number(o.final_amount || 0);
            const vatAmt   = Math.max(0, finalAmt - (subTotal - discount));

            document.getElementById('md-subtotal').innerText      = subTotal.toLocaleString('vi-VN') + ' đ';
            document.getElementById('md-discount').innerText      = '-' + discount.toLocaleString('vi-VN') + ' đ';
            document.getElementById('md-vat-label').innerText     = `Thuế VAT (${vatPct}%):`;
            document.getElementById('md-vat-amount').innerText    = Math.round(vatAmt).toLocaleString('vi-VN') + ' đ';
            document.getElementById('md-final-amount').innerText  = finalAmt.toLocaleString('vi-VN') + ' đ';
            document.getElementById('md-customer-pay').innerText  = Number(o.customer_pay || finalAmt).toLocaleString('vi-VN') + ' đ';
            document.getElementById('md-change-amount').innerText = Number(o.change_amount || 0).toLocaleString('vi-VN') + ' đ';

            // Đổ timeline Audit Log
            const logs = o.parsed_audit_log || [];
            document.getElementById('md-audit-log-list').innerHTML = logs.map(l => `
                <div class="om-audit-item">
                    <span class="om-audit-dot"></span>
                    <div class="small fw-bold text-dark">${escapeHtml(l.time)} — ${escapeHtml(l.actor)}</div>
                    <div class="small text-muted">${escapeHtml(l.action)}</div>
                </div>
            `).join('');

            // Admin/Manager hủy trực tiếp; Cashier gửi yêu cầu hủy nếu đơn còn hiệu lực
            const cancelBtn = document.getElementById('md-btn-cancel-order');
            if (cancelBtn) {
                if (!['cancelled', 'refunded'].includes(o.order_status)) {
                    cancelBtn.classList.remove('d-none');
                    cancelBtn.onclick = () => {
                        orderDetailModal.hide();
                        openCancelOrderModal(o.id, o.order_code);
                    };
                } else {
                    cancelBtn.classList.add('d-none');
                }
            }

            if (autoPrint) {
                printCurrentReceipt();
            } else {
                orderDetailModal.show();
            }
        });
}

// Dựng mẫu phiếu in nhiệt 80mm và gọi lệnh in trình duyệt
function printCurrentReceipt() {
    if (!activeReceiptData) return;
    const o = activeReceiptData;
    const printZone = document.getElementById('omReceiptPrintZone');

    const itemsHtml = (o.items || []).map(it => `
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
            <span>${escapeHtml(it.product_name)} x${it.quantity}</span>
            <span>${Number(it.subtotal).toLocaleString('vi-VN')}</span>
        </div>
    `).join('');

    printZone.innerHTML = `
        <div style="text-align:center; border-bottom:1px dashed #000; padding-bottom:6px; margin-bottom:8px;">
            <strong style="font-size:14px;">SMART F&B POS</strong><br>
            <span>HÓA ĐƠN THANH TOÁN (IN LẠI)</span><br>
            <span>Số HĐ: ${escapeHtml(o.order_code)}</span><br>
            <span>Ngày: ${formatDateTime(o.created_at)}</span>
        </div>
        <div style="margin-bottom:8px; border-bottom:1px dashed #000; padding-bottom:6px;">
            <div>Thu ngân: ${escapeHtml(o.cashier_name || 'NV01')}</div>
            <div>Khách hàng: ${escapeHtml(o.customer_name || 'Khách vãng lai')}</div>
        </div>
        <div style="border-bottom:1px dashed #000; padding-bottom:6px; margin-bottom:8px;">
            ${itemsHtml}
        </div>
        <div style="display:flex; justify-content:space-between;"><span>Tạm tính:</span><span>${Number(o.total_amount).toLocaleString('vi-VN')}đ</span></div>
        <div style="display:flex; justify-content:space-between;"><span>Giảm giá:</span><span>-${Number(o.discount).toLocaleString('vi-VN')}đ</span></div>
        <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:13px; margin-top:4px;">
            <span>TỔNG CỘNG:</span><span>${Number(o.final_amount).toLocaleString('vi-VN')}đ</span>
        </div>
        <div style="text-align:center; margin-top:12px; border-top:1px dashed #000; padding-top:6px;">
            Cảm ơn quý khách & Hẹn gặp lại!
        </div>
    `;

    printZone.classList.remove('d-none');
    window.print();
    printZone.classList.add('d-none');
}

// Mở hộp thoại xác nhận hủy đơn
function openCancelOrderModal(orderId, orderCode) {
    document.getElementById('cancel-order-id').value = orderId;
    document.getElementById('cancel-order-code-label').innerText = orderCode;
    document.getElementById('cancel-reason-input').value = '';
    const choice = document.getElementById('cancel-stock-action'); if (choice) choice.value = '';
    cancelInlineError('cancel-inline-error', '');
    cancelOrderModal.show();
}
function openCancelOrderModalFromBtn(btn) {
    const orderId   = Number(btn.getAttribute('data-order-id'));
    const orderCode = btn.getAttribute('data-order-code') || '';
    openCancelOrderModal(orderId, orderCode);
}
function setCancelReason(text) {
    document.getElementById('cancel-reason-input').value = text;
}

// Gửi yêu cầu hủy hóa đơn lên máy chủ
function cancelInlineError(id, message) {
    const el = document.getElementById(id);
    if (el) { el.textContent = message; el.classList.toggle('d-none', !message); }
}
async function submitCancelOrder() {
    const orderId = Number(document.getElementById('cancel-order-id').value);
    const reason = document.getElementById('cancel-reason-input').value.trim();
    const cashier = OM_EFFECTIVE_ROLE === 'cashier';
    const stockAction = document.getElementById('cancel-stock-action')?.value || '';
    if (!reason || (!cashier && !stockAction)) {
        cancelInlineError('cancel-inline-error', !reason ? 'Vui lòng nhập lý do hủy.' : 'Vui lòng chọn cách xử lý tồn kho.'); return;
    }
    const btn = document.getElementById('cancel-submit'); if (btn.disabled) return; btn.disabled = true;
    cancelInlineError('cancel-inline-error', '');
    try {
        const r = await fetch(`${OM_API}/orderManage/${cashier ? 'requestCancel' : 'cancelOrder'}`, {
            method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({order_id:orderId,reason,stock_action:stockAction})
        });
        const res = await r.json();
        if (!res.success) throw new Error(res.message || 'Không thể hủy hóa đơn.');
        cancelOrderModal.hide(); showOmToast(res.message); loadOrders(currentPage); loadCancelRequests(); loadCancelledOrders(); window.refreshSmartNotices?.();
    } catch(e) { cancelInlineError('cancel-inline-error', e.message || 'Không thể kết nối.'); }
    finally { btn.disabled = false; }
}

// Xuất báo cáo Excel theo đúng bộ lọc đang áp dụng
function exportOrdersExcel() {
    const params = new URLSearchParams({
        keyword:     document.getElementById('om-search-input').value.trim(),
        date_preset: activeDatePreset,
        date_from:   document.getElementById('om-date-from').value,
        date_to:     document.getElementById('om-date-to').value,
        channel:     document.getElementById('om-filter-channel').value,
        status:      document.getElementById('om-filter-status').value,
        payment:     document.getElementById('om-filter-payment').value
    });
    window.location.href = `${OM_API}/orderManage/exportExcel?${params.toString()}`;
}

function formatDateTime(dateStr) {
    if (!dateStr) return '--';
    const d = new Date(dateStr);
    return d.toLocaleString('vi-VN', {
        hour: '2-digit', minute: '2-digit',
        day: '2-digit', month: '2-digit', year: 'numeric'
    });
}

function escapeHtml(str) {
    return String(str || '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function loadOrderReservations() {
    const tbody = document.getElementById('om-reservations-tbody');
    if (!tbody) return;
    fetch(`${OM_API}/orderManage/getReservations`).then(r => r.json()).then(res => {
        if (!res.success) throw new Error(res.message || 'Không thể tải lịch đặt bàn');
        const filter=document.getElementById('om-reservation-filter')?.value || 'active';
        const rows = (res.reservations || []).filter(r=>filter==='all' || (filter==='active' ? ['pending','confirmed'].includes(r.status) : ['cancelled','completed'].includes(r.status)));
        if (!rows.length) { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Chưa có lịch đặt bàn.</td></tr>'; return; }
        const labels = {pending:'Chờ xác nhận', confirmed:'Đã xác nhận', completed:'Khách đã nhận bàn', cancelled:'Đã hủy'};
        const badges = {pending:'bg-warning text-dark', confirmed:'bg-primary', completed:'bg-success', cancelled:'bg-danger'};
        tbody.innerHTML = rows.map(r => {
            const dt = r.reservation_time ? new Date(String(r.reservation_time).replace(' ', 'T')) : null;
        const when = dt && !Number.isNaN(dt.getTime()) ? dt.toLocaleString('vi-VN') : '—';
            const loc = [r.branch_name, r.area_name, r.table_name].filter(Boolean).join(' · ');
            const note = r.status === 'cancelled' ? (r.cancel_reason || 'Không ghi rõ lý do') : (r.note || '—');
            const pending = Number(r.cancel_pending)===1;
            const canCancel = ['pending','confirmed'].includes(r.status) && !pending;
            const action = canCancel ? `<button class="btn btn-sm btn-outline-danger" data-reservation-id="${Number(r.id)}" data-customer="${escapeHtml(r.customer_name || 'Khách')}" onclick="openReservationCancelFromButton(this)">${OM_CAN_MANAGE ? 'Hủy trực tiếp' : 'Yêu cầu hủy'}</button>` : '—';
            return `<tr><td class="text-nowrap">${escapeHtml(when)}</td><td>${escapeHtml(loc)}</td><td><strong>${escapeHtml(r.customer_name || 'Khách')}</strong><small class="d-block text-muted">${escapeHtml(r.customer_phone || '')}</small></td><td class="text-center">${Number(r.guest_count || 0)}</td><td class="text-center"><span class="badge ${pending ? 'bg-warning text-dark' : (badges[r.status] || 'bg-secondary')}">${pending ? 'Chờ duyệt hủy' : (labels[r.status] || escapeHtml(r.status))}</span></td><td>${escapeHtml(note)}${r.status === 'cancelled' && r.cancelled_by ? `<small class="d-block text-muted">Người hủy: ${escapeHtml(r.cancelled_by)}</small>` : ''}<div class="mt-2">${action}</div></td></tr>`;
        }).join('');
    }).catch(() => { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Không thể tải lịch đặt bàn.</td></tr>'; });
}


function loadReservationCancelRequests() {
    const tbody = document.getElementById('om-reservation-cancel-requests');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-3 text-muted">Đang tải yêu cầu...</td></tr>';
    fetch(`${OM_API}/orderManage/getReservationCancelRequests`, {cache:'no-store'}).then(r=>r.json()).then(res=>{
        if (!res.success) throw new Error(res.message || 'Không tải được yêu cầu hủy.');
        const rows=res.requests||[];
        const labels={pending:'Chờ duyệt',approved:'Đã duyệt',rejected:'Đã từ chối'};
        const badges={pending:'bg-warning text-dark',approved:'bg-success',rejected:'bg-secondary'};
        tbody.innerHTML=rows.map(r=>{
            const when=r.requested_at ? new Date(String(r.requested_at).replace(' ','T')).toLocaleString('vi-VN') : '—';
            const actions=OM_CAN_MANAGE && r.status==='pending'
                ? `<button class="btn btn-sm btn-success me-1" onclick="reviewReservationCancel(${Number(r.id)},'approved')">Duyệt</button><button class="btn btn-sm btn-outline-danger" onclick="reviewReservationCancel(${Number(r.id)},'rejected')">Từ chối</button>`
                : `<small class="text-muted">${escapeHtml(r.reviewed_by_name||'—')}${r.review_reason ? ' · '+escapeHtml(r.review_reason) : ''}</small>`;
            const appointment=r.reservation_time ? new Date(String(r.reservation_time).replace(' ','T')).toLocaleString('vi-VN') : '—';
            return `<tr><td class="text-nowrap">${escapeHtml(when)}</td><td><strong>${escapeHtml(r.customer_name)}</strong><small class="d-block text-muted">${escapeHtml(appointment)} · ${escapeHtml(r.branch_name)} · ${escapeHtml(r.table_name)}</small></td><td>${escapeHtml(r.requested_by_name)}</td><td>${escapeHtml(r.reason)}</td><td><span class="badge ${badges[r.status]||'bg-secondary'}">${labels[r.status]||escapeHtml(r.status)}</span></td><td class="text-end">${actions}</td></tr>`;
        }).join('') || '<tr><td colspan="6" class="text-center py-4 text-muted">Chưa có yêu cầu hủy đặt bàn.</td></tr>';
    }).catch(error=>{tbody.innerHTML=`<tr><td colspan="6" class="text-center text-danger py-3">${escapeHtml(error.message)}</td></tr>`;});
}

function loadCancelRequests() {
    const tbody = document.getElementById('om-cancel-requests-tbody');
    if (!tbody) return;
    fetch(`${OM_API}/orderManage/getCancelRequests`).then(r => r.json()).then(res => {
        if (!res.success) throw new Error(res.message || 'Không thể tải yêu cầu hủy');
        const rows = res.requests || [];
        if (!rows.length) { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Chưa có yêu cầu hủy đơn.</td></tr>'; return; }
        const labels = {pending:'Chờ duyệt', approved:'Đã duyệt', rejected:'Đã từ chối'};
        const badges = {pending:'bg-warning text-dark', approved:'bg-success', rejected:'bg-secondary'};
        tbody.innerHTML = rows.map(r => {
            const when = r.requested_at ? new Date(String(r.requested_at).replace(' ', 'T')).toLocaleString('vi-VN') : '—';
            const actions = (OM_EFFECTIVE_ROLE === 'admin' || OM_EFFECTIVE_ROLE === 'manager') && r.status === 'pending'
                ? `<div class="d-flex justify-content-end gap-1"><button class="btn btn-sm btn-success" onclick="reviewCancelRequest(${Number(r.id)}, 'approved')">Duyệt</button><button class="btn btn-sm btn-outline-danger" onclick="reviewCancelRequest(${Number(r.id)}, 'rejected')">Từ chối</button></div>`
                : (r.reviewed_by_name ? `<small class="text-muted">${escapeHtml(r.reviewed_by_name)}</small>` : '—');
            return `<tr><td class="text-nowrap">${escapeHtml(when)}</td><td class="fw-bold">${escapeHtml(r.order_code || ('#'+r.order_id))}</td><td>${escapeHtml(r.requested_by_name || r.cashier_name || '')}</td><td>${escapeHtml(r.reason || '')}</td><td class="text-center"><span class="badge ${badges[r.status] || 'bg-secondary'}">${labels[r.status] || escapeHtml(r.status)}</span></td><td>${actions}</td></tr>`;
        }).join('');
    }).catch(() => { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Không thể tải yêu cầu hủy. Kiểm tra migration Vòng 3.</td></tr>'; });
}

function loadCancelledOrders() {
    const tbody = document.getElementById('om-cancelled-orders-tbody');
    if (!tbody) return;
    fetch(`${OM_API}/orderManage/getCancelledOrders`).then(r => r.json()).then(res => {
        if (!res.success) throw new Error(res.message || 'Không thể tải lịch sử hủy');
        const rows = res.orders || [];
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Chưa có hóa đơn hủy/hoàn tiền.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => {
            const when = r.created_at ? new Date(String(r.created_at).replace(' ', 'T')).toLocaleString('vi-VN') : '—';
            const statusText = r.order_status === 'refunded' ? 'Đã hoàn tiền' : 'Đã hủy';
            return `<tr><td class="text-nowrap">${escapeHtml(when)}</td><td class="fw-bold">${escapeHtml(r.order_code || ('#' + r.id))}</td><td>${escapeHtml(r.branch_name || '—')}</td><td>${escapeHtml(r.cashier_name || '—')}</td><td class="text-end text-nowrap">${Number(r.final_amount || 0).toLocaleString('vi-VN')} đ</td><td>${escapeHtml(r.cancel_reason || statusText)}<small class="d-block text-muted">${statusText} · ${escapeHtml(({restore:'Hoàn tồn',waste:'Không hoàn tồn (hao hụt)',none:'Chưa xuất tồn'})[r.stock_action] || 'Chưa có thông tin xử lý tồn')}</small></td></tr>`;
        }).join('');
    }).catch(() => {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Không thể tải lịch sử hóa đơn hủy.</td></tr>';
    });
}

async function reviewCancelRequest(requestId, decision) {
    const isApprove = decision === 'approved';
    if (isApprove) {
        document.getElementById('approve-request-id').value = requestId;
        document.getElementById('approve-stock-action').value = '';
        cancelInlineError('approve-inline-error', '');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('approveCancelModal')).show();
        return;
    }
    const result = await showCustomActionDialog({
        title: isApprove ? 'Duyệt yêu cầu hủy đơn' : 'Từ chối yêu cầu hủy đơn',
        message: isApprove
            ? 'Xác nhận duyệt yêu cầu? Hệ thống sẽ thực hiện hủy/hoàn tiền theo nghiệp vụ.'
            : 'Xác nhận từ chối yêu cầu hủy đơn.',
        type: isApprove ? 'warning' : 'danger',
        confirmText: isApprove ? 'Duyệt yêu cầu' : 'Từ chối',
        inputLabel: isApprove ? '' : 'Lý do từ chối (bắt buộc)',
        placeholder: 'Nhập lý do từ chối...',
        required: !isApprove
    });
    if (!result.confirmed) return;

    fetch(`${OM_API}/orderManage/reviewCancelRequest`, {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({request_id: requestId, decision, review_reason: result.value})
    }).then(r => r.json()).then(res => {
        showOmToast(res.message || (res.success ? 'Đã xử lý yêu cầu.' : 'Không thể xử lý yêu cầu.'), res.success ? 'success' : 'error');
        if (res.success) { loadCancelRequests(); loadOrders(currentPage); window.refreshSmartNotices?.(); }
    }).catch(() => showOmToast('Không thể kết nối để xử lý yêu cầu.', 'error'));
}


async function submitCancelApproval() {
    const requestId = Number(document.getElementById('approve-request-id').value);
    const stock_action = document.getElementById('approve-stock-action').value;
    if (!stock_action) { cancelInlineError('approve-inline-error','Vui lòng chọn cách xử lý tồn kho.'); return; }
    const btn = document.getElementById('approve-cancel-submit'); if (btn.disabled) return; btn.disabled = true;
    cancelInlineError('approve-inline-error','');
    try {
        const r = await fetch(`${OM_API}/orderManage/reviewCancelRequest`, {
            method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({request_id:requestId,decision:'approved',stock_action})
        });
        const res = await r.json();
        if (!res.success) throw new Error(res.message || 'Không thể duyệt hủy.');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('approveCancelModal')).hide();
        showOmToast(res.message); loadCancelRequests(); loadOrders(currentPage); loadCancelledOrders(); window.refreshSmartNotices?.();
    } catch(e) { cancelInlineError('approve-inline-error', e.message || 'Không thể kết nối.'); }
    finally { btn.disabled = false; }
}

async function openReservationCancel(reservationId, customerName) {
    const result = await showCustomActionDialog({
        title: OM_CAN_MANAGE ? 'Hủy lịch đặt bàn' : 'Gửi yêu cầu hủy đặt bàn',
        message: `${OM_CAN_MANAGE ? 'Bạn đang hủy trực tiếp lịch đặt bàn' : 'Yêu cầu hủy lịch đặt bàn'} của ${customerName}. Vui lòng ghi rõ lý do.`,
        type: 'danger',
        confirmText: OM_CAN_MANAGE ? 'Xác nhận hủy' : 'Gửi yêu cầu',
        inputLabel: 'Lý do hủy (bắt buộc)',
        placeholder: 'Nhập lý do hủy đặt bàn...',
        required: true
    });
    if (!result.confirmed) return;

    const endpoint = OM_CAN_MANAGE ? 'cancelReservationDirect' : 'requestReservationCancel';
    fetch(`${OM_API}/orderManage/${endpoint}`, {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({reservation_id:reservationId, reason:result.value})
    }).then(r=>r.json()).then(res=>{
        showOmToast(res.message || 'Đã xử lý.', res.success ? 'success':'error');
        if(res.success){loadOrderReservations();loadReservationCancelRequests();window.refreshSmartNotices?.();}
    }).catch(()=>showOmToast('Không thể kết nối để xử lý hủy đặt bàn.','error'));
}


async function reviewReservationCancel(requestId, decision) {
    const isApprove = decision === 'approved';
    const result = await showCustomActionDialog({
        title: isApprove ? 'Duyệt yêu cầu hủy đặt bàn' : 'Từ chối yêu cầu hủy đặt bàn',
        message: isApprove ? 'Xác nhận duyệt và hủy lịch đặt bàn?' : 'Xác nhận từ chối yêu cầu hủy đặt bàn?',
        type: isApprove ? 'warning' : 'danger',
        confirmText: isApprove ? 'Duyệt yêu cầu' : 'Từ chối',
        inputLabel: isApprove ? '' : 'Lý do từ chối (bắt buộc)',
        placeholder: 'Nhập lý do từ chối...',
        required: !isApprove
    });
    if (!result.confirmed) return;

    fetch(`${OM_API}/orderManage/reviewReservationCancelRequest`, {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({request_id:requestId,decision,review_reason:result.value})
    }).then(r=>r.json()).then(res=>{
        showOmToast(res.message || 'Đã xử lý.',res.success?'success':'error');
        if(res.success){loadOrderReservations();loadReservationCancelRequests();window.refreshSmartNotices?.();}
    }).catch(()=>showOmToast('Không thể kết nối để duyệt yêu cầu.','error'));
}

function openReservationCancelFromButton(button) { openReservationCancel(Number(button.dataset.reservationId), button.dataset.customer || 'Khách'); }
