<?php // $currencyStats is the owner-scoped Billing::billingStats snapshot. ?>
<section class="bg-white rounded-xl p-4 border border-gray-100 overflow-x-auto" aria-label="Billing totals by currency">
    <h2 class="font-semibold mb-2">Billing totals by currency</h2>
    <p class="text-sm text-gray-500 mb-3">Collections show completed payments less completed refunds for the current database calendar month. Currencies are reported separately.</p>
    <?php if ($currencyStats['reconciliation_required']): ?>
    <p role="alert" class="text-red-700"><?= (int)$currencyStats['reconciliation_required'] ?> payment or refund records need reconciliation and are excluded from collection totals.</p>
    <?php endif ?>
    <table class="w-full text-sm">
        <thead><tr><th scope="col" class="text-left p-2">Currency</th><th scope="col" class="text-right p-2">Receivable</th><th scope="col" class="text-right p-2">Payments this month</th><th scope="col" class="text-right p-2">Refunds this month</th><th scope="col" class="text-right p-2">Net collected this month</th></tr></thead>
        <tbody>
        <?php foreach ($currencyStats['by_currency'] as $currency => $totals): ?>
            <tr><th scope="row" class="text-left p-2"><?= e($currency) ?></th>
            <?php foreach (['total_receivable','monthly_gross','monthly_refunded','monthly_collected'] as $field): ?>
                <td class="text-right p-2"><?= e(format_currency($totals[$field], $currency)) ?></td>
            <?php endforeach ?>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</section>
