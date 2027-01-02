<?php

namespace App\Services;

use App\Models\NotificationRecipient;
use App\Models\NotificationSetting;
use App\Models\Order;
use App\Models\QrDamageReport;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    /**
     * Lấy danh sách ID người dùng theo mục tiêu gửi.
     */
    public static function resolveUserIds(string $targetType, array $targetIds = []): array
    {
        $userIds = [];

        switch ($targetType) {
            case 'all':
                $userIds = User::pluck('id')->all();
                break;

            case 'market_group':
                if (!empty($targetIds)) {
                    $userIds = DB::table('market_group_user')
                        ->whereIn('market_group_id', $targetIds)
                        ->pluck('user_id')
                        ->all();
                }
                break;

            case 'role':
                if (!empty($targetIds)) {
                    $numericIds = array_values(array_filter(array_map(fn ($v) => is_numeric($v) ? (int) $v : null, $targetIds)));
                    $nameVals   = array_values(array_filter(array_map(fn ($v) => !is_numeric($v) ? trim((string) $v) : '', $targetIds)));

                    $rolesQuery = \Spatie\Permission\Models\Role::query();
                    $rolesQuery->where(function ($rq) use ($numericIds, $nameVals) {
                        if (!empty($numericIds)) {
                            $rq->whereIn('id', $numericIds);
                        }
                        if (!empty($nameVals)) {
                            if (!empty($numericIds)) {
                                $rq->orWhereIn('name', $nameVals);
                            } else {
                                $rq->whereIn('name', $nameVals);
                            }
                        }
                    });

                    $rolesMatched = $rolesQuery->get(['id', 'name']);
                    $roleNames = $rolesMatched->pluck('name')->all();
                    $roleIds   = $rolesMatched->pluck('id')->all();

                    if (!empty($roleNames) || !empty($roleIds)) {
                        $userIds = User::where(function ($q) use ($roleNames, $roleIds) {
                            if (!empty($roleNames)) {
                                $q->whereHas('roles', fn($sq) => $sq->whereIn('name', $roleNames));
                            }
                            if (!empty($roleIds)) {
                                $q->orWhereIn('role_id', $roleIds);
                            }
                        })->pluck('id')->all();
                    }
                }
                break;

            case 'user':
                $userIds = array_map('intval', $targetIds);
                break;
        }

        return array_values(array_unique(array_filter($userIds)));
    }

    /**
     * Tạo thông báo và phân phối tới danh sách người nhận.
     */
    public static function createNotification(array $data, array $recipientUserIds): ?SystemNotification
    {
        $recipientUserIds = array_values(array_unique(array_filter($recipientUserIds)));
        if (empty($recipientUserIds)) {
            return null;
        }

        return DB::transaction(function () use ($data, $recipientUserIds) {
            $notification = SystemNotification::create([
                'sender_id'   => $data['sender_id'] ?? auth()->id(),
                'type'        => $data['type'] ?? 'manual',
                'title'       => $data['title'],
                'content'     => $data['content'],
                'link'        => $data['link'] ?? null,
                'target_type' => $data['target_type'] ?? 'user',
                'target_ids'  => $data['target_ids'] ?? null,
                'data'        => $data['data'] ?? null,
            ]);

            $now = now();
            $records = [];
            foreach ($recipientUserIds as $uId) {
                $records[] = [
                    'notification_id' => $notification->id,
                    'user_id'         => $uId,
                    'is_read'         => false,
                    'read_at'         => null,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ];
            }

            NotificationRecipient::insert($records);

            return $notification;
        });
    }

    /**
     * Gửi thông báo thủ công từ giao diện Quản lý thông báo.
     */
    public static function sendManualNotification(
        string $title,
        string $content,
        string $targetType,
        array $targetIds = [],
        ?string $link = null,
        ?int $senderId = null,
        string $type = 'manual'
    ): ?SystemNotification {
        $recipientUserIds = self::resolveUserIds($targetType, $targetIds);

        return self::createNotification([
            'sender_id'   => $senderId ?: auth()->id(),
            'type'        => $type,
            'title'       => $title,
            'content'     => $content,
            'link'        => $link,
            'target_type' => $targetType,
            'target_ids'  => $targetIds,
        ], $recipientUserIds);
    }

    /**
     * Lấy danh sách User nhận thông báo của một đơn hàng.
     * Gồm: Nhân viên thuộc Nhóm thị trường của khách + Các Chức vụ nhận mặc định (Admin, Quản lý...).
     */
    public static function getOrderNotificationRecipients(Order $order): array
    {
        $recipientUserIds = [];

        // 1. Nhân viên thuộc tất cả các nhóm thị trường của khách hàng
        $marketGroupIds = $order->customer?->getAllMarketGroupIds() ?? [];
        if (!empty($marketGroupIds)) {
            $mgUsers = DB::table('market_group_user')
                ->whereIn('market_group_id', $marketGroupIds)
                ->pluck('user_id')
                ->all();
            $recipientUserIds = array_merge($recipientUserIds, $mgUsers);
        }

        // 2. Chức vụ nhận thông báo mặc định (cấu hình trong setting hoặc mặc định Admin)
        $defaultRoles = (array) NotificationSetting::get('default_notify_roles', ['Admin']);
        if (!in_array('Admin', $defaultRoles)) {
            $defaultRoles[] = 'Admin';
        }

        $roleNames = array_values(array_unique(array_filter($defaultRoles)));
        $roleIds = \Spatie\Permission\Models\Role::whereIn('name', $roleNames)->pluck('id')->all();

        $roleUserIds = User::where(function ($q) use ($roleNames, $roleIds) {
            $q->whereHas('roles', fn($sq) => $sq->whereIn('name', $roleNames))
              ->orWhereIn('role_id', $roleIds);
        })->pluck('id')->all();

        $recipientUserIds = array_merge($recipientUserIds, $roleUserIds);

        return array_values(array_unique(array_filter($recipientUserIds)));
    }

    /**
     * Bắn thông báo khi có đơn hàng mới (mới đẩy đơn).
     */
    public static function notifyOrderCreated(Order $order): ?SystemNotification
    {
        $recipients = self::getOrderNotificationRecipients($order);
        if (empty($recipients)) {
            return null;
        }

        $typeNames = [
            'acrylic'     => 'Acrylic',
            'glass'       => 'Kính nhôm',
            'min_late'    => 'Min/Late',
            'min_late_bm' => 'Min-Late BM',
            'Flywood'     => 'Flywood',
            'lic'         => 'Gia công lic',
            'service'     => 'Gia công dịch vụ',
        ];
        $typeName = $typeNames[$order->type] ?? ucfirst($order->type);

        $totalMoneyStr = number_format($order->total_amount, 0, ',', '.') . 'đ';
        $title = "Đơn hàng mới: {$order->order_code}";
        $content = "Khách: {$order->customer_name} | Trị giá: {$totalMoneyStr} ({$typeName})";
        $link = route('orders.show', $order);

        return self::createNotification([
            'sender_id'   => auth()->id(),
            'type'        => 'order_created',
            'title'       => $title,
            'content'     => $content,
            'link'        => $link,
            'target_type' => 'order_stakeholders',
            'target_ids'  => $recipients,
            'data'        => [
                'order_id'      => $order->id,
                'order_code'    => $order->order_code,
                'customer_name' => $order->customer_name,
                'total_amount'  => $order->total_amount,
                'type'          => $order->type,
            ],
        ], $recipients);
    }

    /**
     * Bắn thông báo khi trạng thái đơn thay đổi (kế toán duyệt, kỹ thuật duyệt, chuyển sản xuất, hủy...).
     */
    public static function notifyOrderStatusChanged(Order $order, string $statusAction, ?string $extraNote = null): ?SystemNotification
    {
        $recipients = self::getOrderNotificationRecipients($order);
        if (empty($recipients)) {
            return null;
        }

        $statusLabels = [
            'accountant_approve'   => 'Kế toán đã duyệt đơn',
            'accountant_unapprove' => 'Kế toán đã hủy duyệt',
            'transferred'          => 'Kỹ thuật duyệt & Chuyển sản xuất',
            'request_edit'         => 'Yêu cầu sửa đơn hàng',
            'sale_request_edit'    => 'Sale xin mở sửa đơn (Chờ Kế toán xác nhận)',
            'approve_sale_edit'    => 'Kế toán đã xác nhận mở sửa đơn',
            'reject_sale_edit'     => 'Kế toán đã từ chối mở sửa đơn',
            'cancelled'            => 'Đã hủy đơn hàng',
            'in_production'        => 'Đang tiến hành sản xuất',
            'completed'            => 'Đã hoàn thành sản xuất',
        ];

        $actionText = $statusLabels[$statusAction] ?? $statusAction;
        $title = "Cập nhật đơn: {$order->order_code}";
        $content = "{$actionText} - Khách: {$order->customer_name}" . ($extraNote ? " (Lý do: {$extraNote})" : '');
        $link = route('orders.show', $order);

        return self::createNotification([
            'sender_id'   => auth()->id(),
            'type'        => 'order_status_changed',
            'title'       => $title,
            'content'     => $content,
            'link'        => $link,
            'target_type' => 'order_stakeholders',
            'target_ids'  => $recipients,
            'data'        => [
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
                'status'     => $statusAction,
            ],
        ], $recipients);
    }

    /**
     * Bắn thông báo khi đơn hàng được cập nhật/chỉnh sửa nội dung.
     */
    public static function notifyOrderUpdated(Order $order): ?SystemNotification
    {
        $recipients = self::getOrderNotificationRecipients($order);
        if (empty($recipients)) {
            return null;
        }

        $userName = auth()->user()?->name ?? 'Người dùng';
        $title = "Đơn {$order->order_code} vừa được chỉnh sửa";
        $content = "{$userName} vừa cập nhật nội dung đơn hàng (Khách: {$order->customer_name})";
        $link = route('orders.show', $order);

        return self::createNotification([
            'sender_id'   => auth()->id(),
            'type'        => 'order_updated',
            'title'       => $title,
            'content'     => $content,
            'link'        => $link,
            'target_type' => 'order_stakeholders',
            'target_ids'  => $recipients,
            'data'        => [
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
            ],
        ], $recipients);
    }

    /**
     * Bắn thông báo khẩn khi xưởng báo cáo mã QR bị rách / mờ / bong tem (kèm ảnh).
     */
    public static function notifyQrDamageReported(QrDamageReport $report): ?SystemNotification
    {
        $notifyRoleNames = array_values(array_unique(array_merge(
            ['Admin', 'Kỹ thuật'],
            (array) NotificationSetting::get('default_notify_roles', ['Admin'])
        )));

        $roleMatched = \Spatie\Permission\Models\Role::whereIn('name', $notifyRoleNames)->get(['id', 'name']);
        $roleNames = $roleMatched->pluck('name')->all();
        $roleIds   = $roleMatched->pluck('id')->all();

        $recipients = [];
        if (!empty($roleNames) || !empty($roleIds)) {
            $recipients = User::where(function ($q) use ($roleNames, $roleIds) {
                if (!empty($roleNames)) {
                    $q->whereHas('roles', fn($sq) => $sq->whereIn('name', $roleNames));
                }
                if (!empty($roleIds)) {
                    $q->orWhereIn('role_id', $roleIds);
                }
            })->pluck('id')->all();
        }

        if ($report->order) {
            $recipients = array_merge($recipients, self::getOrderNotificationRecipients($report->order));
        }

        if (auth()->id()) {
            $recipients[] = (int) auth()->id();
        }

        $recipients = array_values(array_unique(array_filter(array_map('intval', $recipients))));
        if (empty($recipients)) {
            $recipients = User::orderBy('id')->limit(3)->pluck('id')->all();
        }
        if (empty($recipients)) {
            return null;
        }

        $codePart = $report->order_code ?: ($report->product_code ?: 'Chưa rõ mã');
        $platePart = ($report->product_code && $report->product_code !== $report->order_code)
            ? " ({$report->product_code})"
            : '';
        $photoUrls = $report->photo_urls;
        $photoCount = count($photoUrls);

        $title = "Báo cáo {$report->issue_type_label}: {$codePart}{$platePart}";
        $noteSummary = $report->note ? Str::limit($report->note, 150) : 'Có ảnh chụp đính kèm';
        $content = "[{$report->step_label}] {$report->reporter_name}: {$noteSummary}"
            . ($photoCount > 0 ? " ({$photoCount} ảnh chụp)" : '');

        $link = route('processes.qr-reports.index', ['highlight' => $report->id], false);

        return self::createNotification([
            'sender_id'   => $report->reported_by ?: auth()->id(),
            'type'        => 'qr_damaged',
            'title'       => $title,
            'content'     => $content,
            'link'        => $link,
            'target_type' => 'role',
            'target_ids'  => $recipients,
            'data'        => [
                'report_id'    => $report->id,
                'order_id'     => $report->order_id,
                'order_code'   => $report->order_code,
                'product_code' => $report->product_code,
                'process_step' => $report->process_step,
                'issue_type'   => $report->issue_type,
                'photo_url'    => $photoUrls[0] ?? null,
                'photo_count'  => $photoCount,
            ],
        ], $recipients);
    }

    /**
     * Lấy danh sách thông báo của người dùng kèm phân trang / giới hạn.
     */
    public static function getUserNotifications(User $user, int $limit = 20, bool $unreadOnly = false)
    {
        $query = NotificationRecipient::with(['notification.sender'])
            ->where('user_id', $user->id)
            ->when($unreadOnly, fn($q) => $q->where('is_read', false))
            ->orderBy('id', 'desc');

        return $query->take($limit)->get();
    }

    /**
     * Lấy số lượng thông báo chưa đọc của người dùng.
     */
    public static function getUnreadCount(User $user): int
    {
        return NotificationRecipient::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();
    }

    /**
     * Đánh dấu 1 thông báo là đã đọc.
     */
    public static function markAsRead(int $recipientId, int $userId): bool
    {
        return (bool) NotificationRecipient::where('id', $recipientId)
            ->where('user_id', $userId)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Đánh dấu tất cả thông báo của user là đã đọc.
     */
    public static function markAllAsRead(int $userId): int
    {
        return NotificationRecipient::where('user_id', $userId)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Định dạng thời gian thân thiện (Ví dụ: Vừa xong, 5 phút trước...).
     */
    public static function formatRelativeTime($carbonDate): string
    {
        if (!$carbonDate) return '';
        $diffSec = (int) abs($carbonDate->diffInSeconds(now()));
        if ($diffSec < 60) {
            return 'Vừa xong';
        }
        if ($diffSec < 3600) {
            return floor($diffSec / 60) . ' phút trước';
        }
        if ($diffSec < 86400) {
            return floor($diffSec / 3600) . ' giờ trước';
        }
        if ($diffSec < 86400 * 2) {
            return 'Hôm qua';
        }
        return $carbonDate->format('d/m/Y H:i');
    }
}
