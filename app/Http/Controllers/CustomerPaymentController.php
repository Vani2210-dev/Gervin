<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerPaymentController extends Controller
{
    protected function normalizeAmountInput(Request $request): void
    {
        if ($request->has('amount')) {
            $raw = trim((string) $request->input('amount', ''));
            $cleaned = str_replace([',', ' ', '.'], ['', '', ''], $raw);
            // Nếu người dùng nhập số âm có dấu chấm thập phân (vd 1000.5) giữ lại tối đa phần nguyên/số hợp lệ khi không dùng dấu phẩy nghìn
            if ($raw !== '' && !str_contains($raw, ',') && preg_match('/^-?\d+\.\d{1,2}$/', $raw)) {
                $cleaned = $raw;
            }
            $request->merge(['amount' => $cleaned]);
        }
    }

    protected function resolveValidatedAmount(Request $request): float
    {
        $amount = (float) $request->input('amount');
        if ($request->input('payment_method') === 'adjustment') {
            $dir = $request->input('adjustment_direction');
            if ($dir === 'add') {
                return -abs($amount);
            }
            if ($dir === 'subtract') {
                return abs($amount);
            }
        }
        return $amount;
    }

    public function store(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thực hiện giao dịch này.');

        $this->normalizeAmountInput($request);
        $isAdjustment = $request->input('payment_method') === 'adjustment';

        $request->validate([
            'payment_date'         => 'required|date',
            'amount'               => ['required', 'numeric', $isAdjustment ? 'not_in:0' : 'gt:0'],
            'payment_method'       => 'required|in:cash,transfer,adjustment,other',
            'adjustment_direction' => 'nullable|in:subtract,add',
            'note'                 => 'nullable|string|max:500',
            'order_id'             => 'nullable|exists:orders,id',
        ], [
            'amount.gt' => 'Số tiền thanh toán phải lớn hơn 0. Nếu cần tăng/giảm trừ công nợ, vui lòng dùng nút Đối trừ công nợ.',
        ]);

        $finalAmount = $this->resolveValidatedAmount($request);

        $customer->customerPayments()->create([
            'payment_date'   => $request->payment_date,
            'amount'         => $finalAmount,
            'payment_method' => $request->payment_method,
            'note'           => $request->note,
            'order_id'       => $request->order_id,
            'created_by'     => Auth::id(),
        ]);

        return redirect()->back()
            ->with('success', $isAdjustment
                ? 'Đã ghi nhận đối trừ công nợ cho khách hàng.'
                : 'Đã ghi nhận đợt thanh toán cho khách hàng.');
    }

    public function update(Request $request, Customer $customer, CustomerPayment $payment)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thực hiện giao dịch này.');

        abort_if($payment->customer_id !== $customer->id, 403);

        $this->normalizeAmountInput($request);
        $method = $request->input('payment_method', $payment->payment_method);
        $isAdjustment = $method === 'adjustment';
        $isDiscount = $method === 'discount' && $payment->payment_method === 'discount';

        $request->validate([
            'payment_date'         => 'required|date',
            'amount'               => ['required', 'numeric', ($isAdjustment || $isDiscount) ? 'not_in:0' : 'gt:0'],
            'payment_method'       => 'required|in:cash,transfer,adjustment,discount,other',
            'adjustment_direction' => 'nullable|in:subtract,add',
            'note'                 => 'nullable|string|max:500',
            'order_id'             => 'nullable|exists:orders,id',
        ], [
            'amount.gt' => 'Số tiền thanh toán phải lớn hơn 0. Nếu cần tăng/giảm trừ công nợ, vui lòng dùng mục Đối trừ công nợ.',
        ]);

        $finalAmount = $this->resolveValidatedAmount($request);

        $payment->update([
            'payment_date'   => $request->payment_date,
            'amount'         => $finalAmount,
            'payment_method' => $method,
            'note'           => $request->note,
            'order_id'       => $request->order_id,
        ]);

        return redirect()->back()
            ->with('success', $isAdjustment ? 'Đã cập nhật đối trừ công nợ.' : 'Đã cập nhật đợt thanh toán.');
    }

    public function destroy(Customer $customer, CustomerPayment $payment)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thực hiện giao dịch này.');

        abort_if($payment->customer_id !== $customer->id, 403);

        $payment->delete();

        return redirect()->back()
            ->with('success', 'Đã xóa đợt thanh toán.');
    }
}
