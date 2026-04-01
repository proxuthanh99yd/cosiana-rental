<?php
/**
 * VNPay Return URL — public-facing payment result page.
 *
 * Variables available:
 *   bool  $success — whether the payment was successful
 *   array $data    — payment details (keys vary by success/failure)
 *
 * @var bool                  $success
 * @var array<string, mixed>  $data
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $success ? 'Thanh toán thành công' : 'Thanh toán thất bại'; ?> — Cosiana</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f0f2f5;
            color: #1a1a2e;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
            max-width: 480px;
            width: 100%;
            padding: 40px 32px;
            text-align: center;
        }
        .icon {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }
        .icon--success { background: #e6f9ee; }
        .icon--fail    { background: #fde8e8; }
        .icon svg { width: 36px; height: 36px; }
        .icon--success svg { color: #22c55e; }
        .icon--fail svg    { color: #ef4444; }

        h1 {
            font-size: 22px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .subtitle {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 24px;
        }
        .details {
            text-align: left;
            border-top: 1px solid #e5e7eb;
            padding-top: 20px;
            margin-top: 4px;
        }
        .details dl {
            display: grid;
            grid-template-columns: 140px 1fr;
            gap: 12px 16px;
        }
        .details dt {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
        }
        .details dd {
            font-size: 14px;
            font-weight: 600;
            word-break: break-all;
        }
        .amount {
            color: #0ea5e9;
            font-size: 16px;
        }
        .error-code {
            color: #ef4444;
        }
        .footer {
            margin-top: 28px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
            font-size: 13px;
            color: #9ca3af;
        }

        @media (max-width: 520px) {
            .card { padding: 28px 20px; }
            .details dl {
                grid-template-columns: 1fr;
                gap: 4px 0;
            }
            .details dt { margin-top: 8px; }
        }
    </style>
</head>
<body>

<div class="card">
    <?php if ($success): ?>
        <div class="icon icon--success">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
        </div>
        <h1>Thanh toán thành công</h1>
        <p class="subtitle">Giao dịch của bạn đã được xử lý thành công.</p>

        <div class="details">
            <dl>
                <?php if (!empty($data['invoice_no'])): ?>
                    <dt>Hóa đơn</dt>
                    <dd><?php echo esc_html((string) $data['invoice_no']); ?></dd>
                <?php endif; ?>

                <dt>Số tiền</dt>
                <dd class="amount"><?php echo esc_html(number_format((float) ($data['amount'] ?? 0), 0, ',', '.')); ?> VND</dd>

                <?php if (!empty($data['transaction_no'])): ?>
                    <dt>Mã giao dịch VNPay</dt>
                    <dd><?php echo esc_html((string) $data['transaction_no']); ?></dd>
                <?php endif; ?>

                <?php if (!empty($data['bank_code'])): ?>
                    <dt>Ngân hàng</dt>
                    <dd><?php echo esc_html((string) $data['bank_code']); ?></dd>
                <?php endif; ?>

                <?php if (!empty($data['txn_ref'])): ?>
                    <dt>Mã tham chiếu</dt>
                    <dd><?php echo esc_html((string) $data['txn_ref']); ?></dd>
                <?php endif; ?>
            </dl>
        </div>

    <?php else: ?>
        <div class="icon icon--fail">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
        </div>
        <h1>Thanh toán không thành công</h1>
        <p class="subtitle">
            <?php echo esc_html((string) ($data['error_message'] ?? 'Đã xảy ra lỗi trong quá trình thanh toán.')); ?>
        </p>

        <div class="details">
            <dl>
                <?php if (!empty($data['invoice_no'])): ?>
                    <dt>Hóa đơn</dt>
                    <dd><?php echo esc_html((string) $data['invoice_no']); ?></dd>
                <?php endif; ?>

                <?php if (!empty($data['amount'])): ?>
                    <dt>Số tiền</dt>
                    <dd class="amount"><?php echo esc_html(number_format((float) $data['amount'], 0, ',', '.')); ?> VND</dd>
                <?php endif; ?>

                <?php if (!empty($data['error_code'])): ?>
                    <dt>Mã lỗi</dt>
                    <dd class="error-code"><?php echo esc_html((string) $data['error_code']); ?></dd>
                <?php endif; ?>

                <?php if (!empty($data['txn_ref'])): ?>
                    <dt>Mã tham chiếu</dt>
                    <dd><?php echo esc_html((string) $data['txn_ref']); ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    <?php endif; ?>

    <div class="footer">
        Vui lòng liên hệ quản lý nếu cần hỗ trợ.
    </div>
</div>

</body>
</html>
