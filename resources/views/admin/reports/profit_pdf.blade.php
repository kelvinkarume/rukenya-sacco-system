<!DOCTYPE html>
<html>
<head>
    <title>Profit Report</title>
    <style>
        body { font-family: Arial, sans-serif; }
    </style>
</head>
<body>
    <h1>Interest on Fully Repaid Loans - {{ $periodLabel }}</h1>
    <p>Recognized interest, capped at contracted 12% flat interest: KES {{ number_format($totalProfit, 2) }}</p>
</body>
</html>