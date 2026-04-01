<?php
/**
 * Tenant Portal — public-facing page showing unpaid invoices.
 *
 * Variables:
 *   array  $tenant   — the authenticated tenant record
 *   array  $invoices — list of unpaid invoices (with contract_no added)
 *   string $token    — the payment token (for building pay links)
 *
 * @var array<string, mixed>                $tenant
 * @var array<int, array<string, mixed>>    $invoices
 * @var string                              $token
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html(sprintf(
        __('Thanh toán — %s', 'cosiana-rental'),
        (string) ($tenant['name'] ?? 'Tenant'),
    )); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f0f2f5;
            color: #1a1a2e;
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 720px;
            margin: 0 auto;
        }
        .header {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
            padding: 24px 28px;
            margin-bottom: 16px;
        }
        .header h1 {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .header .subtitle {
            font-size: 14px;
            color: #6b7280;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
            margin-bottom: 12px;
            overflow: hidden;
        }
        .card-body {
            padding: 20px 24px;
        }
        .invoice-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .invoice-info { flex: 1; min-width: 200px; }
        .invoice-no {
            font-size: 15px;
            font-weight: 600;
            color: #1a1a2e;
        }
        .invoice-meta {
            font-size: 13px;
            color: #6b7280;
            margin-top: 4px;
        }
        .invoice-meta span {
            display: inline-block;
            margin-right: 12px;
        }
        .invoice-amount {
            text-align: right;
            min-width: 120px;
        }
        .amount-total {
            font-size: 13px;
            color: #6b7280;
            text-decoration: line-through;
        }
        .amount-remaining {
            font-size: 17px;
            font-weight: 700;
            color: #0ea5e9;
        }
        .amount-same {
            font-size: 17px;
            font-weight: 700;
            color: #0ea5e9;
        }
        .invoice-actions {
            min-width: 100px;
            text-align: right;
        }
        .btn-pay {
            display: inline-block;
            background: #0ea5e9;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 10px 20px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background .15s;
        }
        .btn-pay:hover { background: #0284c7; }
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-pending  { background: #fef3c7; color: #92400e; }
        .badge-partial  { background: #dbeafe; color: #1e40af; }
        .badge-overdue  { background: #fde8e8; color: #991b1b; }
        .empty-state {
            text-align: center;
            padding: 48px 24px;
            color: #6b7280;
        }
        .empty-state svg {
            width: 48px;
            height: 48px;
            color: #d1d5db;
            margin-bottom: 16px;
        }
        .empty-state p {
            font-size: 15px;
        }
        .footer {
            text-align: center;
            padding: 20px;
            font-size: 13px;
            color: #9ca3af;
        }

        @media (max-width: 600px) {
            body { padding: 12px; }
            .card-body { padding: 16px; }
            .invoice-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            .invoice-amount { text-align: left; }
            .invoice-actions {
                text-align: left;
                width: 100%;
            }
            .btn-pay {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <h1><?php echo esc_html(sprintf(
            __('Xin chào, %s', 'cosiana-rental'),
            (string) ($tenant['name'] ?? ''),
        )); ?></h1>
        <p class="subtitle"><?php esc_html_e('Danh sách hóa đơn cần thanh toán', 'cosiana-rental'); ?></p>
    </div>

    <?php if (empty($invoices)): ?>
        <div class="card">
            <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <p><?php esc_html_e('Bạn không có hóa đơn nào cần thanh toán.', 'cosiana-rental'); ?></p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($invoices as $inv):
            $total     = (int) ($inv['total_amount'] ?? 0);
            $paid      = (int) ($inv['paid_amount'] ?? 0);
            $deposit   = (int) ($inv['deposit_applied_amount'] ?? 0);
            $remaining = $total - $paid - $deposit;
            $status    = (string) ($inv['status'] ?? 'pending');
            $payable   = in_array($status, ['pending', 'partial'], true) && $remaining > 0;

            $badgeClass = match ($status) {
                'partial' => 'badge-partial',
                'overdue' => 'badge-overdue',
                default   => 'badge-pending',
            };
            $badgeLabel = match ($status) {
                'partial' => __('Thanh toán một phần', 'cosiana-rental'),
                'overdue' => __('Quá hạn', 'cosiana-rental'),
                default   => __('Chờ thanh toán', 'cosiana-rental'),
            };

            $payUrl = home_url('/thanh-toan/?token=' . urlencode($token) . '&pay=' . (int) $inv['id']);
        ?>
        <div class="card">
            <div class="card-body">
                <div class="invoice-row">
                    <div class="invoice-info">
                        <div class="invoice-no">
                            <?php echo esc_html((string) ($inv['invoice_no'] ?? '')); ?>
                            <span class="badge <?php echo esc_attr($badgeClass); ?>"><?php echo esc_html($badgeLabel); ?></span>
                        </div>
                        <div class="invoice-meta">
                            <?php if (!empty($inv['contract_no'])): ?>
                                <span><?php echo esc_html((string) $inv['contract_no']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($inv['due_date'])): ?>
                                <span><?php echo esc_html(sprintf(
                                    __('Hạn: %s', 'cosiana-rental'),
                                    wp_date('d/m/Y', strtotime((string) $inv['due_date'])),
                                )); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="invoice-amount">
                        <?php if ($paid > 0 || $deposit > 0): ?>
                            <div class="amount-total"><?php echo esc_html(number_format($total, 0, ',', '.')); ?> VND</div>
                            <div class="amount-remaining"><?php echo esc_html(number_format($remaining, 0, ',', '.')); ?> VND</div>
                        <?php else: ?>
                            <div class="amount-same"><?php echo esc_html(number_format($total, 0, ',', '.')); ?> VND</div>
                        <?php endif; ?>
                    </div>

                    <div class="invoice-actions">
                        <?php if ($payable): ?>
                            <a href="<?php echo esc_url($payUrl); ?>" class="btn-pay">
                                <?php esc_html_e('Thanh toán', 'cosiana-rental'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="footer">
        <?php esc_html_e('Vui lòng liên hệ quản lý nếu cần hỗ trợ.', 'cosiana-rental'); ?>
    </div>
</div>

</body>
</html>
