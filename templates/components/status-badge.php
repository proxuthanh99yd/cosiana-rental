<?php
/**
 * Template: Status Badge
 *
 * Renders a colored status badge.
 *
 * Expected variables:
 *   $status (string) - The status key (e.g., 'active', 'pending', 'overdue')
 *
 * @package Cosiana\Rental
 */

$colors = [
    'active'     => '#00a32a',
    'available'  => '#00a32a',
    'verified'   => '#00a32a',
    'paid'       => '#00a32a',
    'confirmed'  => '#00a32a',
    'pending'    => '#dba617',
    'reserved'   => '#dba617',
    'partial'    => '#dba617',
    'expired'    => '#787c82',
    'terminated' => '#787c82',
    'cancelled'  => '#787c82',
    'overdue'    => '#d63638',
    'rejected'   => '#d63638',
    'occupied'   => '#2271b1',
];
$color = $colors[$status] ?? '#787c82';
$labels = [
    'active'     => __('Active', 'cosiana-rental'),
    'available'  => __('Available', 'cosiana-rental'),
    'verified'   => __('Verified', 'cosiana-rental'),
    'paid'       => __('Paid', 'cosiana-rental'),
    'confirmed'  => __('Confirmed', 'cosiana-rental'),
    'pending'    => __('Pending', 'cosiana-rental'),
    'reserved'   => __('Reserved', 'cosiana-rental'),
    'partial'    => __('Partial', 'cosiana-rental'),
    'expired'    => __('Expired', 'cosiana-rental'),
    'terminated' => __('Terminated', 'cosiana-rental'),
    'cancelled'  => __('Cancelled', 'cosiana-rental'),
    'overdue'    => __('Overdue', 'cosiana-rental'),
    'rejected'   => __('Rejected', 'cosiana-rental'),
    'occupied'   => __('Occupied', 'cosiana-rental'),
];
$label = $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
?>
<span class="cosiana-status-badge" style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:12px;font-weight:500;color:#fff;background-color:<?php echo esc_attr($color); ?>;">
    <?php echo esc_html($label); ?>
</span>
