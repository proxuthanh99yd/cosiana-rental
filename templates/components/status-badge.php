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

$labels = [
    'active'     => __('Active', 'cosiana-rental'),
    'booking'    => __('Booking', 'cosiana-rental'),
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
    'voided'     => __('Voided', 'cosiana-rental'),
    'occupied'   => __('Occupied', 'cosiana-rental'),
];
$label = $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
?>
<span class="cosiana-status-badge cosiana-badge--<?php echo esc_attr($status); ?>">
    <?php echo esc_html($label); ?>
</span>
