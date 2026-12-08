<?php

namespace App\Services\Concerns;

use App\Models\AcrylicOrderItem;
use App\Models\AcrylicOrderItemCode;
use App\Models\GlassOrderItem;
use App\Models\GlassOrderItemCode;
use App\Models\MinLateOrderItem;
use App\Models\MinLateOrderItemCode;
use App\Models\Order;
use App\Models\OrderSupply;
use App\Models\WoodBoardPrice;

trait HandlesMixedSupplies
{
    /**
     * Flexible validation rules supporting mixed Acrylic (Lic), Glass (Kính), and Min-Late (Gia công) supplies.
     */
    protected function mixedSupplyValidationRules(): array
    {
        return [
            'type'                                         => 'nullable|string|in:acrylic,glass,min_late,Flywood,flywood,lic,service',
            'supplies.*.supply_type'                       => 'nullable|string|in:acrylic,glass,min_late,Flywood,flywood,lic,gia_cong',
            'supplies.*.items.*.product_name'              => 'nullable|string|max:255',
            'supplies.*.items.*.quantity'                  => 'nullable|integer|min:1',
            'supplies.*.items.*.wing_quantity'             => 'nullable|integer|min:1',
            'supplies.*.items.*.unit_price'                => 'nullable|numeric|min:0',
            'supplies.*.items.*.wing_opening_direction'    => 'nullable|string|max:100',
            'supplies.*.items.*.aluminum_color'            => 'nullable|string|max:100',
            'supplies.*.items.*.glass_color'               => 'nullable|string|max:100',
            'supplies.*.items.*.unit'                      => 'nullable|string|max:50',
            'supplies.*.items.*.area_m2'                   => 'nullable|numeric|min:0',
            'supplies.*.items.*.edge_gluing'               => 'nullable|array',
            'supplies.*.items.*.straight_paste_length'     => 'nullable|numeric|min:0',
            'supplies.*.items.*.beveled_length'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.vat_moi_length'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.ban_rong_40_59'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.ban_rong_17_39'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.ban_rong_25_35'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.beveled_handle'            => 'nullable|numeric|min:0',
            'supplies.*.items.*.cnc'                       => 'nullable|integer',
            'supplies.*.items.*.direction'                 => 'nullable|max:100',
            'supplies.*.items.*.grain_direction'           => 'nullable|max:100',
            'payment_details.*.price_only'                 => 'nullable',
        ];
    }

    /**
     * Remove all existing supplies, item records across all 3 types, and their piece codes cleanly.
     */
    protected function cleanupMixedOrderSupplies(Order $order): void
    {
        $existingSupplyIds = $order->supplies()->pluck('id')->toArray();
        if (!empty($existingSupplyIds)) {
            $acrylicIds = AcrylicOrderItem::whereIn('order_supply_id', $existingSupplyIds)->pluck('id')->toArray();
            if (!empty($acrylicIds)) {
                AcrylicOrderItemCode::whereIn('acrylic_order_item_id', $acrylicIds)->delete();
                AcrylicOrderItem::whereIn('id', $acrylicIds)->delete();
            }

            $minLateIds = MinLateOrderItem::whereIn('order_supply_id', $existingSupplyIds)->pluck('id')->toArray();
            if (!empty($minLateIds)) {
                MinLateOrderItemCode::whereIn('min_late_order_item_id', $minLateIds)->delete();
                MinLateOrderItem::whereIn('id', $minLateIds)->delete();
            }

            $glassIds = GlassOrderItem::whereIn('order_supply_id', $existingSupplyIds)->pluck('id')->toArray();
            if (!empty($glassIds)) {
                GlassOrderItemCode::whereIn('glass_order_item_id', $glassIds)->delete();
                GlassOrderItem::whereIn('id', $glassIds)->delete();
            }
        }
        $order->supplies()->delete();
    }

    /**
     * Calculate supplies total across mixed supply types (Acrylic & Glass items contribute; Min-Late bills via payment_details).
     */
    protected function calculateMixedSuppliesTotal(array $supplies, bool $isRework = false, ?string $defaultOrderType = null): float
    {
        if ($isRework) {
            return 0;
        }

        $total = 0;
        $fallbackType = OrderSupply::normalizeSupplyType($defaultOrderType) ?? 'acrylic';

        foreach ($supplies as $supply) {
            $sType = OrderSupply::normalizeSupplyType($supply['supply_type'] ?? null) ?? $fallbackType;
            if ($sType === 'min_late') {
                continue;
            }
            if (!isset($supply['items']) || !is_array($supply['items'])) {
                continue;
            }

            foreach ($supply['items'] as $item) {
                $rawTotal = is_string($item['total_price'] ?? null)
                    ? str_replace('.', '', $item['total_price'])
                    : ($item['total_price'] ?? null);
                $rawUnitPrice = is_string($item['unit_price'] ?? null)
                    ? str_replace('.', '', $item['unit_price'])
                    : ($item['unit_price'] ?? 0);

                if ($sType === 'glass') {
                    $itemTotal = ($rawTotal !== null && $rawTotal !== '')
                        ? floatval($rawTotal)
                        : (floatval($rawUnitPrice) * floatval($item['area_m2'] ?: ($item['wing_quantity'] ?? 0)));
                } else {
                    $itemTotal = ($rawTotal !== null && $rawTotal !== '')
                        ? floatval($rawTotal)
                        : (floatval($rawUnitPrice) * floatval($item['quantity'] ?? 0));
                }

                $total += $itemTotal;
            }
        }

        return $total;
    }

    /**
     * Save mixed supplies (Lic/Acrylic, Glass, Min-Late) and their piece codes.
     */
    protected function saveMixedSuppliesAndItems(Order $order, array $suppliesData): void
    {
        $pieceIndexByPrefix = [];
        $fallbackType = OrderSupply::normalizeSupplyType($order->type) ?? 'acrylic';

        foreach ($suppliesData as $supplyData) {
            $supplyType = OrderSupply::normalizeSupplyType($supplyData['supply_type'] ?? null) ?? $fallbackType;

            if ($supplyType === 'acrylic') {
                $supplyQty = $this->calculateAcrylicNonLaborQty($supplyData);
            } else {
                $supplyQty = $supplyData['quantity'] ?? 1;
            }

            $orderSupply = OrderSupply::create([
                'order_id'          => $order->id,
                'supply_type'       => $supplyType,
                'order_supply_code' => $supplyData['order_supply_code'] ?? null,
                'supply_name'       => $supplyData['supply_name'] ?? 'Vật tư',
                'quantity'          => $supplyQty,
                'inventory_action'  => $supplyData['inventory_action'] ?? 'add',
                'warehouse_id'      => $supplyData['warehouse_id'] ?? null,
                'formula'           => $supplyData['formula'] ?? null,
            ]);

            if (!isset($supplyData['items']) || !is_array($supplyData['items'])) {
                continue;
            }

            $supplyCodePart = $orderSupply->order_supply_code ?? '';
            $orderCodePrefix = !empty($order->order_code) ? $order->order_code : ('NHAP.' . $order->id);
            $prefix = $orderCodePrefix . ($supplyCodePart !== '' ? '.' . $supplyCodePart : '');

            if ($supplyType === 'glass') {
                foreach ($supplyData['items'] as $item) {
                    $height = $item['height'] ?? 0;
                    $width = $item['width'] ?? 0;
                    $wingQuantity = $item['wing_quantity'] ?? ($item['quantity'] ?? 1);
                    $areaM2 = $item['area_m2'] ?? (($height * $width * $wingQuantity) / 1000000);

                    $rawUnitPrice = is_string($item['unit_price'] ?? null) ? str_replace('.', '', $item['unit_price']) : ($item['unit_price'] ?? 0);
                    $unitPrice = round(floatval($rawUnitPrice));
                    $rawTotalPrice = is_string($item['total_price'] ?? null) ? str_replace('.', '', $item['total_price']) : ($item['total_price'] ?? null);
                    $totalPrice = ($rawTotalPrice !== null && $rawTotalPrice !== '') ? round(floatval($rawTotalPrice)) : round($areaM2 > 0 ? ($areaM2 * $unitPrice) : ($wingQuantity * $unitPrice));

                    $orderItem = GlassOrderItem::create([
                        'order_supply_id'        => $orderSupply->id,
                        'product_name'           => $item['product_name'] ?? '',
                        'thickness'              => $item['thickness'] ?? null,
                        'wing_opening_direction' => $item['wing_opening_direction'] ?? null,
                        'aluminum_color'         => $item['aluminum_color'] ?? null,
                        'glass_color'            => $item['glass_color'] ?? null,
                        'height'                 => $item['height'] ?? null,
                        'width'                  => $item['width'] ?? null,
                        'unit'                   => $item['unit'] ?? 'Bộ',
                        'wing_quantity'          => $wingQuantity,
                        'area_m2'                => $areaM2,
                        'unit_price'             => $unitPrice,
                        'total_price'            => $totalPrice,
                        'notes'                  => $item['notes'] ?? null,
                        'old_size'               => $item['old_size'] ?? null,
                        'formula'                => $item['formula'] ?? null,
                    ]);

                    $startIndex = $pieceIndexByPrefix[$prefix] ?? 1;
                    $qty = intval($wingQuantity) ?: 1;
                    for ($i = 0; $i < $qty; $i++) {
                        $orderItem->codes()->create([
                            'product_id' => $prefix . '.' . ($startIndex + $i),
                            'status'     => [],
                        ]);
                    }
                    $pieceIndexByPrefix[$prefix] = $startIndex + $qty;
                }
            } elseif ($supplyType === 'min_late') {
                foreach ($supplyData['items'] as $item) {
                    $orderItem = MinLateOrderItem::create([
                        'order_supply_id'       => $orderSupply->id,
                        'name'                  => $item['product_name'] ?? ($item['name'] ?? ''),
                        'thickness'             => $item['thickness'] ?? null,
                        'size'                  => [
                            'height' => $item['height'] ?? ($item['size']['height'] ?? null),
                            'width'  => $item['width'] ?? ($item['size']['width'] ?? null),
                        ],
                        'quantity'              => $item['quantity'] ?? 1,
                        'bevel'                 => $item['bevel'] ?? null,
                        'edge_gluing'           => $item['edge_gluing'] ?? [],
                        'straight_paste_length' => $item['straight_paste_length'] ?? 0,
                        'beveled_length'        => $item['beveled_length'] ?? 0,
                        'vat_moi_length'        => $item['vat_moi_length'] ?? 0,
                        'ban_rong_40_59'        => $item['ban_rong_40_59'] ?? 0,
                        'ban_rong_17_39'        => $item['ban_rong_17_39'] ?? 0,
                        'ban_rong_25_35'        => $item['ban_rong_25_35'] ?? 0,
                        'beveled_handle'        => $item['beveled_handle'] ?? 0,
                        'cnc'                   => $item['cnc'] ?? 0,
                        'direction'             => $item['direction'] ?? null,
                        'notes'                 => $item['notes'] ?? null,
                        'old_size'              => $item['old_size'] ?? null,
                        'formula'               => $item['formula'] ?? null,
                    ]);

                    $startIndex = $pieceIndexByPrefix[$prefix] ?? 1;
                    $qty = intval($item['quantity'] ?? 1) ?: 1;
                    for ($i = 0; $i < $qty; $i++) {
                        $orderItem->codes()->create([
                            'product_id' => $prefix . '.' . ($startIndex + $i),
                            'status'     => [],
                        ]);
                    }
                    $pieceIndexByPrefix[$prefix] = $startIndex + $qty;
                }
            } else {
                $boardHasGrain = false;
                if (!empty($orderSupply->order_supply_code)) {
                    $boardPrice = WoodBoardPrice::with('board')->where('code', $orderSupply->order_supply_code)->first();
                    if ($boardPrice && $boardPrice->has_grain) {
                        $boardHasGrain = true;
                    }
                }

                foreach ($supplyData['items'] as $item) {
                    $rawUnitPrice = is_string($item['unit_price'] ?? null) ? str_replace('.', '', $item['unit_price']) : ($item['unit_price'] ?? 0);
                    $unitPrice = round(floatval($rawUnitPrice));
                    $rawTotalPrice = is_string($item['total_price'] ?? null) ? str_replace('.', '', $item['total_price']) : ($item['total_price'] ?? null);
                    $totalPrice = ($rawTotalPrice !== null && $rawTotalPrice !== '') ? round(floatval($rawTotalPrice)) : round($unitPrice * floatval($item['quantity'] ?? 0));

                    $heightVal = trim((string) ($item['height'] ?? ''));
                    $grainDirection = isset($item['grain_direction']) ? trim((string) $item['grain_direction']) : '';
                    if ($boardHasGrain) {
                        if ($grainDirection === '' || $grainDirection === '0' || $grainDirection === '1') {
                            $grainDirection = $heightVal !== '' ? $heightVal : '0';
                        }
                    } else {
                        $grainDirection = '0';
                    }

                    $orderItem = AcrylicOrderItem::create([
                        'order_supply_id'    => $orderSupply->id,
                        'product_name'        => $item['product_name'] ?? '',
                        'thickness'           => $item['thickness'] ?? null,
                        'height'              => $item['height'] ?? null,
                        'width'               => $item['width'] ?? null,
                        'grain_direction'     => $grainDirection,
                        'edge_bevel'          => $item['edge_bevel'] ?? null,
                        'wing_area'           => $item['wing_area'] ?? null,
                        'molding_length'      => $item['molding_length'] ?? null,
                        'quantity'            => $item['quantity'] ?? 1,
                        'unit_price'          => $unitPrice,
                        'total_price'         => $totalPrice,
                        'notes'               => $item['notes'] ?? null,
                        'bevel'               => $item['bevel'] ?? null,
                        'vertical_grain_cnc'  => $item['vertical_grain_cnc'] ?? null,
                        'offset_left'         => isset($item['offset_left'])   && $item['offset_left']   !== '' ? intval($item['offset_left'])   : null,
                        'offset_right'        => isset($item['offset_right'])  && $item['offset_right']  !== '' ? intval($item['offset_right'])  : null,
                        'offset_top'          => isset($item['offset_top'])    && $item['offset_top']    !== '' ? intval($item['offset_top'])    : null,
                        'offset_bottom'       => isset($item['offset_bottom']) && $item['offset_bottom'] !== '' ? intval($item['offset_bottom']) : null,
                        'mill_left'           => isset($item['mill_left'])     && $item['mill_left']     !== '' ? intval($item['mill_left'])     : null,
                        'mill_right'          => isset($item['mill_right'])    && $item['mill_right']    !== '' ? intval($item['mill_right'])    : null,
                        'mill_top'            => isset($item['mill_top'])      && $item['mill_top']      !== '' ? intval($item['mill_top'])      : null,
                        'mill_bottom'         => isset($item['mill_bottom'])   && $item['mill_bottom']   !== '' ? intval($item['mill_bottom'])   : null,
                        'mill_width'          => isset($item['mill_width'])    && $item['mill_width']    !== '' ? intval($item['mill_width'])    : null,
                        'mill_depth'          => isset($item['mill_depth'])    && $item['mill_depth']    !== '' ? intval($item['mill_depth'])    : null,
                        'mill_left_2'         => isset($item['mill_left_2'])   && $item['mill_left_2']   !== '' ? intval($item['mill_left_2'])   : null,
                        'mill_right_2'        => isset($item['mill_right_2'])  && $item['mill_right_2']  !== '' ? intval($item['mill_right_2'])  : null,
                        'mill_top_2'          => isset($item['mill_top_2'])    && $item['mill_top_2']    !== '' ? intval($item['mill_top_2'])    : null,
                        'mill_bottom_2'       => isset($item['mill_bottom_2']) && $item['mill_bottom_2'] !== '' ? intval($item['mill_bottom_2']) : null,
                        'mill_width_2'        => isset($item['mill_width_2'])  && $item['mill_width_2']  !== '' ? intval($item['mill_width_2'])  : null,
                        'mill_depth_2'        => isset($item['mill_depth_2'])  && $item['mill_depth_2']  !== '' ? intval($item['mill_depth_2'])  : null,
                        'old_size'            => $item['old_size'] ?? null,
                        'formula'             => $item['formula'] ?? null,
                    ]);

                    $isLabor = (!empty($item['is_labor']) && $item['is_labor'] == '1')
                        || (($item['product_name'] ?? '') === 'Công giả dày');

                    if (!$isLabor) {
                        $startIndex = $pieceIndexByPrefix[$prefix] ?? 1;
                        $qty = intval($item['quantity'] ?? 1) ?: 1;
                        for ($i = 0; $i < $qty; $i++) {
                            $orderItem->codes()->create([
                                'product_id' => $prefix . '.' . ($startIndex + $i),
                                'status'     => [],
                            ]);
                        }
                        $pieceIndexByPrefix[$prefix] = $startIndex + $qty;
                    }
                }
            }
        }
    }

    protected function calculateAcrylicNonLaborQty(array $supplyData): float
    {
        $qty = 0;
        if (isset($supplyData['items']) && is_array($supplyData['items'])) {
            foreach ($supplyData['items'] as $item) {
                $isLabor = (!empty($item['is_labor']) && $item['is_labor'] == '1')
                    || (($item['product_name'] ?? '') === 'Công giả dày');
                if (!$isLabor) {
                    $qty += floatval($item['quantity'] ?? 0);
                }
            }
        }
        if ($qty <= 0 && isset($supplyData['quantity'])) {
            $qty = floatval($supplyData['quantity']);
        }
        return $qty > 0 ? $qty : 1;
    }
}
