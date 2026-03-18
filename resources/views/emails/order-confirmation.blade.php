<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 24px; }
        .header { background: #1a1a2e; color: #fff; padding: 24px; border-radius: 8px 8px 0 0; }
        .body { background: #f9f9f9; padding: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { background: #eee; padding: 8px; text-align: left; }
        td { padding: 8px; border-bottom: 1px solid #ddd; }
        .total { font-size: 1.2em; font-weight: bold; }
        .footer { text-align: center; padding: 16px; font-size: 12px; color: #999; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h2>Order Confirmed ✓</h2>
        <p>Order #{{ $order->increment_id }}</p>
    </div>
    <div class="body">
        <p>Hi {{ $order->customer_full_name }},</p>
        <p>Thank you for your order! We're getting it ready.</p>

        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Qty</th>
                    <th>Price</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->items as $item)
                <tr>
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->qty_ordered }}</td>
                    <td>{{ $order->order_currency_code }} {{ number_format($item->base_price, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <p class="total" style="text-align:right; margin-top:16px;">
            Total: {{ $order->order_currency_code }} {{ number_format($order->base_grand_total, 2) }}
        </p>
    </div>
    <div class="footer">
        {{ config('app.name') }} &mdash; {{ config('app.url') }}
    </div>
</div>
</body>
</html>
