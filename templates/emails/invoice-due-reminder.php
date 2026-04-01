<?php
/**
 * Email Template: Invoice Due Reminder
 *
 * Expected variables:
 *   $tenantName  (string)
 *   $invoiceNo   (string)
 *   $contractNo  (string)
 *   $dueDate     (string) Y-m-d
 *   $amount      (int) total_amount in VND
 *   $paidAmount  (int) paid_amount in VND
 *   $daysBefore  (int)
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;

$remaining = $amount - $paidAmount;
$formattedAmount = number_format($remaining, 0, ',', '.');
$formattedDueDate = wp_date(get_option('date_format'), strtotime($dueDate));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
                    <!-- Header -->
                    <tr>
                        <td style="background:#2271b1;padding:24px 32px;">
                            <h1 style="margin:0;color:#ffffff;font-size:20px;font-weight:600;">
                                Cosiana Rental
                            </h1>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:32px;">
                            <p style="margin:0 0 16px;font-size:15px;color:#1d2327;line-height:1.6;">
                                Xin chào <strong><?php echo esc_html($tenantName); ?></strong>,
                            </p>

                            <p style="margin:0 0 24px;font-size:15px;color:#50575e;line-height:1.6;">
                                <?php if ($daysBefore > 0) : ?>
                                    Hoá đơn <strong><?php echo esc_html($invoiceNo); ?></strong> sẽ đến hạn thanh toán trong <strong><?php echo esc_html((string) $daysBefore); ?> ngày</strong> nữa.
                                <?php else : ?>
                                    Hoá đơn <strong><?php echo esc_html($invoiceNo); ?></strong> đã đến hạn thanh toán hôm nay.
                                <?php endif; ?>
                            </p>

                            <!-- Invoice Details -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;margin-bottom:24px;">
                                <tr>
                                    <td style="padding:16px 20px;border-bottom:1px solid #dcdcde;">
                                        <span style="font-size:13px;color:#787c82;">Hoá đơn</span><br>
                                        <strong style="font-size:15px;color:#1d2327;"><?php echo esc_html($invoiceNo); ?></strong>
                                    </td>
                                    <td style="padding:16px 20px;border-bottom:1px solid #dcdcde;text-align:right;">
                                        <span style="font-size:13px;color:#787c82;">Hợp đồng</span><br>
                                        <strong style="font-size:15px;color:#1d2327;"><?php echo esc_html($contractNo); ?></strong>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:16px 20px;">
                                        <span style="font-size:13px;color:#787c82;">Ngày đến hạn</span><br>
                                        <strong style="font-size:15px;color:#1d2327;"><?php echo esc_html($formattedDueDate); ?></strong>
                                    </td>
                                    <td style="padding:16px 20px;text-align:right;">
                                        <span style="font-size:13px;color:#787c82;">Số tiền cần thanh toán</span><br>
                                        <strong style="font-size:20px;color:#d63638;"><?php echo esc_html($formattedAmount); ?> ₫</strong>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:14px;color:#50575e;line-height:1.6;">
                                Vui lòng thanh toán trước ngày <strong><?php echo esc_html($formattedDueDate); ?></strong> để tránh phát sinh phí trễ hạn.
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background:#f6f7f7;padding:20px 32px;border-top:1px solid #dcdcde;">
                            <p style="margin:0;font-size:12px;color:#787c82;line-height:1.5;">
                                Email này được gửi tự động từ hệ thống quản lý cho thuê Cosiana Rental.
                                Vui lòng không trả lời email này.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
