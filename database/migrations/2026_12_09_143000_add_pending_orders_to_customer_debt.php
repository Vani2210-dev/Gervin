<?php

use App\Models\Customer;
use App\Models\Order;
use App\Services\CustomerDebtService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $pendingOrdersByCustomer = Order::where('status', 'pending')
            ->whereNotNull('customer_id')
            ->whereNotNhapKho()
            ->where(function ($q) {
                $q->whereNull('board_return_status')
                    ->orWhere('board_return_status', '!=', 'returned');
            })
            ->get(['id', 'customer_id', 'total_amount'])
            ->groupBy('customer_id');

        foreach ($pendingOrdersByCustomer as $customerId => $orders) {
            DB::transaction(function () use ($customerId, $orders) {
                $customer = Customer::find($customerId);
                if (!$customer) {
                    return;
                }

                $pendingAmount = (float) $orders->sum(function ($order) {
                    return round($order->total_amount ?? 0, -3);
                });

                if ($pendingAmount != 0.0) {
                    $customer->increment('debt', $pendingAmount);
                    $customer->refresh();
                }

                CustomerDebtService::syncCustomerDailyDebts($customer);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $pendingOrdersByCustomer = Order::where('status', 'pending')
            ->whereNotNull('customer_id')
            ->whereNotNhapKho()
            ->where(function ($q) {
                $q->whereNull('board_return_status')
                    ->orWhere('board_return_status', '!=', 'returned');
            })
            ->get(['id', 'customer_id', 'total_amount'])
            ->groupBy('customer_id');

        foreach ($pendingOrdersByCustomer as $customerId => $orders) {
            DB::transaction(function () use ($customerId, $orders) {
                $customer = Customer::find($customerId);
                if (!$customer) {
                    return;
                }

                $pendingAmount = (float) $orders->sum(function ($order) {
                    return round($order->total_amount ?? 0, -3);
                });

                if ($pendingAmount != 0.0) {
                    $customer->decrement('debt', $pendingAmount);
                    $customer->refresh();
                }

                CustomerDebtService::syncCustomerDailyDebts($customer);
            });
        }
    }
};
