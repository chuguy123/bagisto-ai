<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 24px; }
        .header { background: #e07b39; color: #fff; padding: 24px; border-radius: 8px 8px 0 0; }
        .body { background: #f9f9f9; padding: 24px; }
        .cta { display: inline-block; margin-top: 16px; padding: 12px 24px;
               background: #e07b39; color: #fff; text-decoration: none; border-radius: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { background: #eee; padding: 8px; text-align: left; }
        td { padding: 8px; border-bottom: 1px solid #ddd; }
        .footer { text-align: center; padding: 16px; font-size: 12px; color: #999; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h2>You left something behind 🛒</h2>
    </div>
    <div class="body">
        <p>Hi {{ $customer->name }},</p>
        <p>You have items waiting in your cart. Come back and complete your purchase!</p>

        @if($cart->items->isNotEmpty())
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Qty</th>
                </tr>
            </thead>
            <tbody>
                @foreach($cart->items as $item)
                <tr>
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->quantity }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif

        <a href="{{ config('app.url') }}/checkout/cart" class="cta">Complete my order</a>
    </div>
    <div class="footer">
        {{ config('app.name') }} &mdash; {{ config('app.url') }}
    </div>
</div>
</body>
</html>
