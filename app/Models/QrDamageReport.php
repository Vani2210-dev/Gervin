<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QrDamageReport extends Model
{
    use HasFactory;

    protected $table = 'qr_damage_reports';

    protected $fillable = [
        'order_id',
        'order_code',
        'product_code',
        'process_step',
        'issue_type',
        'note',
        'photos',
        'reported_by',
        'reporter_name',
        'status',
        'resolved_by',
        'resolved_at',
        'resolution_note',
    ];

    protected $casts = [
        'photos'      => 'array',
        'resolved_at' => 'datetime',
    ];

    public const STEP_LABELS = [
        'pressing'     => 'Ép ván',
        'plate-export' => 'Xuất tấm',
        'cnc'          => 'Cắt CNC',
        'cnc-don'      => 'Cắt CNC Đơn',
        'cnc-doi'      => 'Cắt CNC Đôi',
        'edge-banding' => 'Dán cạnh',
        'finishing'    => 'Làm đẹp',
        'qc'           => 'Kiểm soát (QC)',
        'packing'      => 'Đóng gói',
        'dispatch'     => 'Xuất xưởng / Nhận hàng',
        'delivery'     => 'Giao hàng',
        'other'        => 'Di chuyển / Khác',
    ];

    public const ISSUE_TYPE_LABELS = [
        'torn'    => 'Rách mã QR',
        'blurred' => 'Mờ / Không quét được',
        'missing' => 'Bong / Mất tem',
        'other'   => 'Sự cố tem khác',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function getStepLabelAttribute(): string
    {
        $step = trim((string) ($this->process_step ?? ''));
        return self::STEP_LABELS[$step] ?? ($step !== '' ? $step : 'Xưởng sản xuất');
    }

    public function getIssueTypeLabelAttribute(): string
    {
        $type = trim((string) ($this->issue_type ?? 'torn'));
        return self::ISSUE_TYPE_LABELS[$type] ?? 'Rách mã QR';
    }

    public function getPhotoUrlsAttribute(): array
    {
        $list = is_array($this->photos) ? $this->photos : [];
        return array_values(array_map(function ($path) {
            $p = ltrim((string) $path, '/');
            if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://')) {
                return $p;
            }
            return route('processes.qr-reports.photo', ['filename' => $p], false);
        }, array_filter($list)));
    }
}
