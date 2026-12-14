<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chuyển toàn bộ các tấm kho DC cũ đang gắn loại FOIL / ACRYLIC FOIL sang MDF 1 mặt (.TP).
     */
    public function up(): void
    {
        if (!Schema::hasTable('dc_stocks') || !Schema::hasTable('wood_board_types')) {
            return;
        }

        $allTypes = DB::table('wood_board_types')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $typeMdf1 = $allTypes->first(function ($t) {
            $p = mb_strtoupper(trim((string) ($t->prefix ?? '')));
            $n = mb_strtolower(trim((string) ($t->name ?? '')));
            return $p === '.TP'
                || str_contains($n, 'mdf 1 mặt')
                || (str_contains($n, 'mdf') && str_contains($n, 'mặt sau') && !str_contains($n, '2'));
        }) ?? $allTypes->first(function ($t) {
            $n = mb_strtolower(trim((string) ($t->name ?? '')));
            return str_contains($n, 'mdf') && !str_contains($n, '2') && !str_contains($n, 'pvc') && !str_contains($n, 'nhựa') && !str_contains($n, 'foil');
        });

        if (!$typeMdf1) {
            $now = now();
            $newId = DB::table('wood_board_types')->insertGetId([
                'name'          => 'MDF MẶT SAU ACRYLIC',
                'prefix'        => '.TP',
                'display_order' => 2,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $typeMdf1 = DB::table('wood_board_types')->where('id', $newId)->first();
        }

        $foilTypeIds = $allTypes
            ->filter(fn ($t) => str_contains(mb_strtolower(trim((string) ($t->name ?? ''))), 'foil'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $priceByBoardId = [];
        if (Schema::hasTable('wood_board_prices')) {
            $priceByBoardId = DB::table('wood_board_prices')
                ->where('wood_board_type_id', $typeMdf1->id)
                ->pluck('code', 'wood_board_id')
                ->all();
        }

        $boardIdByColor = [];
        if (Schema::hasTable('wood_boards')) {
            foreach (DB::table('wood_boards')->select(['id', 'color_code'])->get() as $wb) {
                $upper = mb_strtoupper(trim((string) $wb->color_code));
                if ($upper !== '') {
                    $boardIdByColor[$upper] = (int) $wb->id;
                }
            }
        }

        $prefix = trim((string) ($typeMdf1->prefix ?? ''));
        if ($prefix === '') {
            $prefix = '.TP';
        }

        DB::table('dc_stocks')
            ->where(function ($q) use ($foilTypeIds) {
                $q->whereRaw('LOWER(COALESCE(board_type, "")) LIKE ?', ['%foil%']);
                if (!empty($foilTypeIds)) {
                    $q->orWhereIn('wood_board_type_id', $foilTypeIds);
                }
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($typeMdf1, $priceByBoardId, $boardIdByColor, $prefix) {
                $now = now();
                foreach ($rows as $row) {
                    $color = trim((string) ($row->color_code ?: $row->board_code ?: ''));
                    $cleanColor = preg_replace('/\.TP(\.(PVC|1M|2M))*$/i', '', $color) ?? $color;
                    $cleanColor = trim($cleanColor);

                    $woodBoardId = $row->wood_board_id ? (int) $row->wood_board_id : null;
                    if (!$woodBoardId && $cleanColor !== '') {
                        $woodBoardId = $boardIdByColor[mb_strtoupper($cleanColor)] ?? null;
                    }

                    $newBoardCode = null;
                    if ($woodBoardId && !empty($priceByBoardId[$woodBoardId])) {
                        $newBoardCode = trim((string) $priceByBoardId[$woodBoardId]);
                    }
                    if (!$newBoardCode) {
                        $newBoardCode = $cleanColor !== '' ? ($cleanColor . $prefix) : trim((string) $row->board_code);
                    }
                    if ($newBoardCode !== '' && !str_contains(mb_strtoupper($newBoardCode), '.TP')) {
                        $newBoardCode .= '.TP';
                    }

                    $updateData = [
                        'wood_board_type_id' => $typeMdf1->id,
                        'board_type'         => $typeMdf1->name,
                        'board_code'         => $newBoardCode,
                        'updated_at'         => $now,
                    ];
                    if ($woodBoardId && !$row->wood_board_id) {
                        $updateData['wood_board_id'] = $woodBoardId;
                    }

                    DB::table('dc_stocks')->where('id', $row->id)->update($updateData);
                }
            });
    }

    public function down(): void
    {
        // Data backfill migration: không hoàn ngược tự động.
    }
};
