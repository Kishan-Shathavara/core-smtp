<?php
/**
 * Professional HTML Test Email template with Core SMTP branding & delivery diagnostics.
 *
 * @package CoreSMTP
 * @var array<string, mixed> $args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$logo_src      = (string) ( $args['logo_src'] ?? '' );
$version       = (string) ( $args['version'] ?? CORE_SMTP_VERSION );
$site_title    = (string) ( $args['site_title'] ?? '' );
$site_domain   = (string) ( $args['site_domain'] ?? '' );
$site_url      = (string) ( $args['site_url'] ?? '' );
$logs_url      = (string) ( $args['logs_url'] ?? '' );
$tools_url     = (string) ( $args['tools_url'] ?? '' );
$conn_name     = (string) ( $args['connection_name'] ?? 'Primary' );
$conn_type     = ! empty( $args['is_primary'] ) ? __( 'Primary', 'core-smtp' ) : __( 'Additional', 'core-smtp' );
$mailer_title  = (string) ( $args['mailer_title'] ?? 'Default (none)' );
$mailer_slug   = (string) ( $args['mailer_slug'] ?? 'mail' );
$from_display  = (string) ( $args['from_display'] ?? '' );
$recipient     = (string) ( $args['recipient'] ?? '' );
$context_label = (string) ( $args['context_label'] ?? 'Admin Test Tool' );
$sent_at_utc   = (string) ( $args['sent_at_utc'] ?? '' );
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html__( 'Core SMTP Test Email', 'core-smtp' ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;-webkit-font-smoothing:antialiased;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;">
	<?php
	echo esc_html(
		sprintf(
			/* translators: 1: Site title, 2: Mailer name. */
			__( 'Test email delivery confirmation from %1$s via Core SMTP (%2$s).', 'core-smtp' ),
			$site_title,
			$mailer_title
		)
	);
	?>
</div>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f4f4f5;padding:32px 16px;">
	<tr>
		<td align="center">
			<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #e4e4e7;border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(24,24,27,0.06);">
				<tr>
					<td style="height:4px;background-color:#7c3aed;font-size:0;line-height:0;">&nbsp;</td>
				</tr>
				<tr>
					<td style="background-color:#18181b;padding:24px 28px;">
						<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
							<tr>
								<td style="vertical-align:middle;">
									<table role="presentation" cellpadding="0" cellspacing="0" border="0">
										<tr>
											<?php if ( '' !== $logo_src ) : ?>
											<td style="vertical-align:middle;padding-right:14px;">
												<img src="<?php echo esc_attr( $logo_src ); ?>" width="44" height="44" alt="<?php echo esc_attr__( 'Core SMTP Logo', 'core-smtp' ); ?>" style="display:block;width:44px;height:44px;border:0;border-radius:11px;">
											</td>
											<?php endif; ?>
											<td style="vertical-align:middle;">
												<div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:-0.01em;line-height:1.2;">
													Core SMTP
													<span style="display:inline-block;margin-left:6px;padding:2px 8px;font-size:11px;font-weight:600;color:#ddd6fe;background-color:#3b0764;border:1px solid #6d28d9;border-radius:999px;vertical-align:middle;">
														v<?php echo esc_html( $version ); ?>
													</span>
												</div>
												<div style="font-size:12px;color:#a1a1aa;margin-top:3px;">
													<?php echo esc_html__( 'WordPress SMTP & Transactional Email Engine', 'core-smtp' ); ?>
												</div>
											</td>
										</tr>
									</table>
								</td>
								<td align="right" style="vertical-align:middle;">
									<span style="display:inline-block;padding:5px 12px;font-size:11px;font-weight:600;color:#a7f3d0;background-color:#064e3b;border:1px solid #047857;border-radius:999px;white-space:nowrap;">
										&#10003; <?php echo esc_html__( 'Test Verified', 'core-smtp' ); ?>
									</span>
								</td>
							</tr>
						</table>
					</td>
				</tr>
				<tr>
					<td style="padding:28px;">
						<div style="display:inline-block;padding:4px 10px;font-size:11px;font-weight:600;color:#065f46;background-color:#ecfdf5;border:1px solid #a7f3d0;border-radius:999px;margin-bottom:14px;">
							<?php echo esc_html__( 'HTML Delivery Confirmed', 'core-smtp' ); ?>
						</div>
						<h1 style="margin:0 0 10px;font-size:21px;font-weight:700;color:#09090b;letter-spacing:-0.02em;line-height:1.3;">
							<?php echo esc_html__( 'Congrats! Your test email was sent successfully.', 'core-smtp' ); ?>
						</h1>
						<p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#52525b;">
							<?php echo esc_html__( 'This message confirms your WordPress site can authenticate and deliver formatted HTML emails through Core SMTP with your active mailer settings.', 'core-smtp' ); ?>
						</p>

						<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#fafafa;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;margin-bottom:22px;">
							<tr>
								<td colspan="2" style="padding:12px 16px;background-color:#f4f4f5;border-bottom:1px solid #e4e4e7;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#52525b;">
									<?php echo esc_html__( 'Delivery Diagnostics', 'core-smtp' ); ?>
								</td>
							</tr>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;width:36%;">
									<?php echo esc_html__( 'Website', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;font-weight:600;color:#18181b;">
									<?php if ( '' !== $site_url ) : ?>
										<a href="<?php echo esc_url( $site_url ); ?>" style="color:#6d28d9;text-decoration:none;font-weight:600;"><?php echo esc_html( $site_title ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $site_title ); ?>
									<?php endif; ?>
									<?php if ( '' !== $site_domain ) : ?>
										<span style="font-weight:400;color:#71717a;"> (<?php echo esc_html( $site_domain ); ?>)</span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'Connection', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;color:#18181b;">
									<strong><?php echo esc_html( $conn_name ); ?></strong>
									<span style="display:inline-block;margin-left:6px;padding:1px 7px;font-size:11px;font-weight:600;color:#6d28d9;background-color:#f5f3ff;border:1px solid #ddd6fe;border-radius:999px;">
										<?php echo esc_html( $conn_type ); ?>
									</span>
								</td>
							</tr>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'Mailer Transport', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;font-weight:600;color:#18181b;">
									<?php echo esc_html( $mailer_title ); ?>
									<span style="font-weight:400;color:#71717a;"> (<?php echo esc_html( $mailer_slug ); ?>)</span>
								</td>
							</tr>
							<?php if ( '' !== $from_display ) : ?>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'From Identity', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;color:#18181b;">
									<?php echo esc_html( $from_display ); ?>
								</td>
							</tr>
							<?php endif; ?>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'Recipient', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;color:#18181b;">
									<?php echo esc_html( $recipient ); ?>
								</td>
							</tr>
							<tr>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'Triggered From', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;border-bottom:1px solid #e4e4e7;font-size:13px;color:#18181b;">
									<?php echo esc_html( $context_label ); ?>
								</td>
							</tr>
							<tr>
								<td style="padding:10px 16px;font-size:12px;font-weight:600;color:#71717a;">
									<?php echo esc_html__( 'Sent At', 'core-smtp' ); ?>
								</td>
								<td style="padding:10px 16px;font-size:13px;color:#18181b;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;">
									<?php echo esc_html( $sent_at_utc ); ?>
								</td>
							</tr>
						</table>

						<?php if ( '' !== $site_url || '' !== $logs_url ) : ?>
						<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#fafafa;border:1px solid #e4e4e7;border-radius:12px;margin-bottom:22px;">
							<tr>
								<td style="padding:18px 20px;text-align:center;">
									<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#52525b;margin-bottom:8px;">
										<?php echo esc_html__( 'Click Link Tracking Test', 'core-smtp' ); ?>
									</div>
									<p style="margin:0 0 14px;font-size:13px;line-height:1.5;color:#52525b;">
										<?php echo esc_html__( 'Click either tracked link below to verify Click Link Tracking in your Core SMTP Email Log:', 'core-smtp' ); ?>
									</p>
									<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;">
										<tr>
											<?php if ( '' !== $site_url ) : ?>
											<td style="padding:4px;">
												<a href="<?php echo esc_url( $site_url ); ?>" style="display:inline-block;padding:11px 20px;background-color:#7c3aed;color:#ffffff;font-size:13px;font-weight:600;text-decoration:none;border-radius:10px;">
													<?php echo esc_html__( 'Verify Click Tracking', 'core-smtp' ); ?> &rarr;
												</a>
											</td>
											<?php endif; ?>
											<?php if ( '' !== $logs_url ) : ?>
											<td style="padding:4px;">
												<a href="<?php echo esc_url( $logs_url ); ?>" style="display:inline-block;padding:10px 18px;background-color:#ffffff;color:#18181b;font-size:13px;font-weight:600;text-decoration:none;border:1px solid #d4d4d8;border-radius:10px;">
													<?php echo esc_html__( 'Open Email Log', 'core-smtp' ); ?>
												</a>
											</td>
											<?php endif; ?>
										</tr>
									</table>
								</td>
							</tr>
						</table>
						<?php endif; ?>

						<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f5f3ff;border-left:4px solid #7c3aed;border-radius:0 10px 10px 0;">
							<tr>
								<td style="padding:14px 16px;font-size:13px;line-height:1.55;color:#4c1d95;">
									<strong style="display:block;margin-bottom:4px;color:#3b0764;">
										<?php echo esc_html__( 'Recommended Next Checks', 'core-smtp' ); ?>
									</strong>
									<?php echo esc_html__( 'Verify your domain MX, SPF, DKIM, and DMARC records with the Local DNS Domain Checker and configure Failure Alerts or a Backup Connection for uninterrupted delivery.', 'core-smtp' ); ?>
									<?php if ( '' !== $tools_url ) : ?>
									<div style="margin-top:8px;">
										<a href="<?php echo esc_url( $tools_url ); ?>" style="color:#6d28d9;font-weight:600;text-decoration:underline;">
											<?php echo esc_html__( 'Run Local DNS Domain Check', 'core-smtp' ); ?> &rarr;
										</a>
									</div>
									<?php endif; ?>
								</td>
							</tr>
						</table>
					</td>
				</tr>
				<tr>
					<td style="background-color:#fafafa;border-top:1px solid #e4e4e7;padding:16px 28px;text-align:center;font-size:12px;color:#71717a;line-height:1.5;">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Plugin version, 2: Site title. */
								__( 'Sent automatically by Core SMTP v%1$s from %2$s.', 'core-smtp' ),
								$version,
								$site_title
							)
						);
						?>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
