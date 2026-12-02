<?php
/**
 * Weekly Summary Report HTML Email template.
 *
 * @package CoreSMTP
 * @var array $args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cur  = $args['current'] ?? [];
$prev = $args['previous'] ?? [];
$top  = $args['top'] ?? [];
?>
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><title><?php echo esc_html__( 'Core SMTP Weekly Summary', 'core-smtp' ); ?></title></head>
<body style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f3f4f6;margin:0;padding:24px;color:#1f2937;">
<div style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb;">
	<div style="background:#1d4ed8;color:#ffffff;padding:20px 24px;">
		<h1 style="margin:0;font-size:20px;"><?php echo esc_html__( 'Core SMTP Weekly Email Summary', 'core-smtp' ); ?></h1>
		<p style="margin:6px 0 0;font-size:13px;opacity:0.9;"><?php echo esc_html( ( $args['site_domain'] ?? '' ) . ' — ' . ( $args['date_range'] ?? '' ) ); ?></p>
	</div>
	<div style="padding:24px;">
		<table style="width:100%;border-collapse:collapse;margin-bottom:20px;">
			<tr>
				<td style="padding:12px;background:#f9fafb;border:1px solid #e5e7eb;text-align:center;">
					<div style="font-size:24px;font-weight:700;"><?php echo esc_html( (string) ( $cur['total'] ?? 0 ) ); ?></div>
					<div style="font-size:12px;color:#6b7280;"><?php esc_html_e( 'Total Emails', 'core-smtp' ); ?> (<?php echo esc_html( (string) ( $prev['total'] ?? 0 ) ); ?> prev)</div>
				</td>
				<td style="padding:12px;background:#f0fdf4;border:1px solid #bbf7d0;text-align:center;">
					<div style="font-size:24px;font-weight:700;color:#15803d;"><?php echo esc_html( (string) ( ( $cur['delivered'] ?? 0 ) + ( $cur['sent'] ?? 0 ) ) ); ?></div>
					<div style="font-size:12px;color:#166534;"><?php esc_html_e( 'Sent / Delivered', 'core-smtp' ); ?></div>
				</td>
				<td style="padding:12px;background:#fef2f2;border:1px solid #fecaca;text-align:center;">
					<div style="font-size:24px;font-weight:700;color:#b91c1c;"><?php echo esc_html( (string) ( $cur['unsent'] ?? 0 ) ); ?></div>
					<div style="font-size:12px;color:#991b1b;"><?php esc_html_e( 'Failed', 'core-smtp' ); ?></div>
				</td>
			</tr>
		</table>
		<?php if ( ! empty( $top ) ) : ?>
			<h2 style="font-size:15px;margin:0 0 10px;"><?php esc_html_e( 'Top Emails Sent', 'core-smtp' ); ?></h2>
			<table style="width:100%;border-collapse:collapse;font-size:13px;">
				<thead><tr style="border-bottom:1px solid #e5e7eb;text-align:left;"><th style="padding:8px 4px;"><?php esc_html_e( 'Subject', 'core-smtp' ); ?></th><th style="padding:8px 4px;"><?php esc_html_e( 'Total', 'core-smtp' ); ?></th><th style="padding:8px 4px;"><?php esc_html_e( 'Opened', 'core-smtp' ); ?></th><th style="padding:8px 4px;"><?php esc_html_e( 'Clicked', 'core-smtp' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $top as $row ) : ?>
					<tr style="border-bottom:1px solid #f3f4f6;">
						<td style="padding:8px 4px;"><?php echo esc_html( (string) $row['subject'] ); ?></td>
						<td style="padding:8px 4px;"><?php echo esc_html( (string) $row['total'] ); ?></td>
						<td style="padding:8px 4px;"><?php echo esc_html( (string) $row['opened'] ); ?></td>
						<td style="padding:8px 4px;"><?php echo esc_html( (string) $row['clicked'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>
</body>
</html>
