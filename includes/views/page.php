<?php
/**
 * The Tools > Staging Scrambler page.
 *
 * @var \NakedCatPlugins\Staging_Scrambler\Admin $this
 * @var array $result The last result: errors, report, results.
 * @var array $form   The last submitted form: tools, production_url.
 */

use NakedCatPlugins\Staging_Scrambler\Environment;
use NakedCatPlugins\Staging_Scrambler\Job;
use NakedCatPlugins\Staging_Scrambler\Ledger;
use NakedCatPlugins\Staging_Scrambler\Survivor_Report;
use NakedCatPlugins\Staging_Scrambler\Tools\Block_Email;
use NakedCatPlugins\Staging_Scrambler\Tools\Block_Outbound;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nss_plugin     = $this->plugin();
$nss_tools      = $nss_plugin->tools();
$nss_refusal    = Environment::refusal_reason();
$nss_production = isset( $form['production_url'] ) && '' !== $form['production_url'] ? $form['production_url'] : Environment::production_address();
$nss_selected   = isset( $form['tools'] ) ? (array) $form['tools'] : ( new \NakedCatPlugins\Staging_Scrambler\Runner( $nss_plugin ) )->default_tool_ids();
$nss_history    = Ledger::history();
$nss_mail_log   = Block_Email::get_log();
$nss_out_log    = Block_Outbound::get_log();
$nss_job        = Job::get();
$nss_report     = Job::last_report();
$nss_running    = $nss_job && 'running' === $nss_job['status'];
$nss_any_on     = (bool) array_filter(
	$nss_tools,
	function ( $tool ) {
		return $tool->reversible() && $tool->is_enabled();
	}
);
?>
<div class="wrap nakedcat-staging-scrambler">
	<h1><?php esc_html_e( 'Staging Scrambler', 'nakedcat-staging-scrambler' ); ?></h1>
	<p class="nakedcat-staging-scrambler-intro"><?php esc_html_e( 'Run this on a staging copy before anyone works on it, especially before you let an AI assistant in. Customers\' personal data is replaced with values that are obviously fake, and the copy can no longer email customers, take real payments or send data to other services.', 'nakedcat-staging-scrambler' ); ?></p>
	<hr class="wp-header-end">
	<style>
		.nakedcat-staging-scrambler-intro { max-width: 60em; font-size: 14px; }
		.nakedcat-staging-scrambler-tools > tbody > tr > th,
		.nakedcat-staging-scrambler-tools > tbody > tr > td { padding: 16px 20px; vertical-align: top; }
		.nakedcat-staging-scrambler-tools > tbody > tr + tr > * { border-top: 1px solid #dcdcde; }
		.nakedcat-staging-scrambler-tools .nss-tool-label { display: grid; grid-template-columns: 24px 1fr; column-gap: 4px; align-items: start; }
		.nakedcat-staging-scrambler-tools .nss-tool-label input { margin: 2px 0 0; }
		.nakedcat-staging-scrambler-tools .nss-tool-id { margin: 6px 0 0 28px; display: inline-block; font-size: 12px; }
		.nakedcat-staging-scrambler-tools td > p:first-child { margin-top: 0; }
		.nakedcat-staging-scrambler-tools td > p:last-child { margin-bottom: 0; }
		.nakedcat-staging-scrambler-tools table.widefat { margin-top: 8px; }
		.nakedcat-staging-scrambler-dry-run h3 { margin: 1em 0 .3em; font-size: 14px; }
		.nakedcat-staging-scrambler-dry-run p { margin: 0 0 .3em; }
		.nss-copy { vertical-align: middle; margin-left: 4px !important; }
		.nss-copy .dashicons { line-height: 26px; font-size: 16px; }
	</style>

	<?php if ( $nss_running ) : ?>
		<meta http-equiv="refresh" content="10">
	<?php endif; ?>

	<?php if ( ! empty( $result['notice'] ) ) : ?>
		<div class="notice notice-info"><p><?php echo esc_html( $result['notice'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! empty( $result['errors'] ) ) : ?>
		<div class="notice notice-error">
			<?php foreach ( $result['errors'] as $nss_error ) : ?>
				<p><?php echo esc_html( $nss_error ); ?></p>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $result['results'] ) ) : ?>
		<div class="notice notice-success">
			<p><strong><?php echo 'restore' === $result['do'] ? esc_html__( 'Restored:', 'nakedcat-staging-scrambler' ) : esc_html__( 'Done. The guards act from the next page load:', 'nakedcat-staging-scrambler' ); ?></strong></p>
			<ul>
				<?php foreach ( $result['results'] as $nss_id => $nss_result ) : ?>
					<li>
						<?php echo empty( $nss_result['ok'] ) ? '&#9888; ' : '&#10003; '; ?>
						<strong><?php echo esc_html( isset( $nss_tools[ $nss_id ] ) ? $nss_tools[ $nss_id ]->label() : $nss_id ); ?></strong>
						<?php foreach ( (array) $nss_result['messages'] as $nss_message ) : ?>
							<br><?php echo false !== strpos( $nss_message, "\n" ) ? '<pre>' . esc_html( $nss_message ) . '</pre>' : esc_html( $nss_message ); ?>
						<?php endforeach; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php elseif ( 'restore' === ( isset( $result['do'] ) ? $result['do'] : '' ) && empty( $result['errors'] ) ) : ?>
		<div class="notice notice-info"><p><?php esc_html_e( 'Nothing to restore.', 'nakedcat-staging-scrambler' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! empty( $result['report'] ) ) : ?>
		<div class="notice notice-info nakedcat-staging-scrambler-dry-run">
			<p><strong><?php esc_html_e( 'Dry run finished. Nothing was changed.', 'nakedcat-staging-scrambler' ); ?></strong>
			<?php if ( empty( $result['errors'] ) ) : ?>
				<?php esc_html_e( 'You can now run it: confirm below and click Run.', 'nakedcat-staging-scrambler' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'You can run it once the problems above are fixed.', 'nakedcat-staging-scrambler' ); ?>
			<?php endif; ?>
			<a href="#nss-confirm"><?php esc_html_e( 'Go to Confirm', 'nakedcat-staging-scrambler' ); ?></a></p>
			<?php $nss_shown = array(); ?>
			<?php foreach ( $result['report'] as $nss_id => $nss_lines ) : ?>
				<?php
				// Lines another tool already showed (the staff kept) are not repeated.
				$nss_lines = array_diff( $nss_lines, $nss_shown );
				$nss_shown = array_merge( $nss_shown, $nss_lines );
				?>
				<h3><?php echo esc_html( $nss_tools[ $nss_id ]->label() ); ?></h3>
				<p><?php echo implode( '<br>', array_map( 'esc_html', $nss_lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by array_map. ?></p>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $nss_job && in_array( $nss_job['status'], array( 'running', 'failed' ), true ) ) : ?>
		<div class="notice <?php echo 'failed' === $nss_job['status'] ? 'notice-error' : 'notice-warning'; ?> nakedcat-staging-scrambler-job">
			<p><strong>
				<?php
				echo 'failed' === $nss_job['status']
					? esc_html__( 'The scrambling job stopped after an error.', 'nakedcat-staging-scrambler' )
					: esc_html__( 'Scrambling in the background. This page reloads every 10 seconds.', 'nakedcat-staging-scrambler' );
				?>
			</strong></p>
			<?php if ( '' !== $nss_job['error'] ) : ?>
				<p><?php echo esc_html( $nss_job['error'] ); ?></p>
			<?php endif; ?>
			<p><?php echo implode( '<br>', array_map( 'esc_html', Job::progress_lines( $nss_job ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by array_map. ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>">
				<?php wp_nonce_field( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>
				<p>
					<button type="submit" name="do" value="resume" class="button"><?php esc_html_e( 'Resume', 'nakedcat-staging-scrambler' ); ?></button>
					<label><input type="checkbox" name="nakedcat_staging_scrambler[stop_confirmed]" value="1"> <?php esc_html_e( 'Stop for good (what was scrambled stays scrambled)', 'nakedcat-staging-scrambler' ); ?></label>
					<button type="submit" name="do" value="stop" class="button"><?php esc_html_e( 'Stop', 'nakedcat-staging-scrambler' ); ?></button>
				</p>
			</form>
		</div>
	<?php endif; ?>

	<?php if ( $nss_report ) : ?>
		<div class="notice notice-<?php echo empty( $nss_report['report']['found'] ) ? 'success' : 'warning'; ?> nakedcat-staging-scrambler-report">
			<p><strong>
				<?php
				/* translators: %s: date */
				echo esc_html( sprintf( __( 'Last scrambling report, %s', 'nakedcat-staging-scrambler' ), wp_date( 'Y-m-d H:i', $nss_report['finished_at'] ) ) );
				?>
			</strong></p>
			<p><?php echo implode( '<br>', array_map( 'esc_html', Job::progress_lines( $nss_report ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by array_map. ?></p>
			<details<?php echo empty( $nss_report['report']['found'] ) ? '' : ' open'; ?>>
				<summary><?php esc_html_e( 'Emails that survived, and order meta not changed', 'nakedcat-staging-scrambler' ); ?></summary>
				<pre><?php echo esc_html( implode( "\n", Survivor_Report::lines( $nss_report['report'] ) ) ); ?></pre>
			</details>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'This copy', 'nakedcat-staging-scrambler' ); ?></h2>
	<?php if ( is_multisite() ) : ?>
		<p><?php esc_html_e( 'This is a site of a multisite network. Everything on this screen applies to this site only, at its own address. To run or restore the guards on every site at once, use WP-CLI with --network. Scrambling is not available on a network.', 'nakedcat-staging-scrambler' ); ?></p>
	<?php endif; ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Address', 'nakedcat-staging-scrambler' ); ?></th>
			<td><code><?php echo esc_html( Environment::current_address() ); ?></code> <?php $this->copy_button( Environment::current_address() ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Production address', 'nakedcat-staging-scrambler' ); ?></th>
			<td><?php echo '' !== Environment::production_address() ? '<code>' . esc_html( Environment::production_address() ) . '</code>' : esc_html__( 'not set', 'nakedcat-staging-scrambler' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Guards', 'nakedcat-staging-scrambler' ); ?></th>
			<td>
				<?php if ( '' !== $nss_refusal ) : ?>
					<strong style="color:#d63638"><?php echo esc_html( $nss_refusal ); ?></strong>
					<?php esc_html_e( 'The tools refuse to run here.', 'nakedcat-staging-scrambler' ); ?>
				<?php elseif ( Environment::is_armed() && $nss_any_on ) : ?>
					<strong style="color:#00a32a"><?php esc_html_e( 'Acting on this copy.', 'nakedcat-staging-scrambler' ); ?></strong>
				<?php elseif ( Environment::was_moved() ) : ?>
					<strong style="color:#d63638"><?php esc_html_e( 'NOT acting: this copy was confirmed at another address or folder. Run again to confirm it here.', 'nakedcat-staging-scrambler' ); ?></strong>
				<?php else : ?>
					<strong style="color:#d63638"><?php esc_html_e( 'NOT acting: no tool has been run on this copy yet.', 'nakedcat-staging-scrambler' ); ?></strong>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Environment type', 'nakedcat-staging-scrambler' ); ?></th>
			<td><code><?php echo esc_html( wp_get_environment_type() ); ?></code></td>
		</tr>
	</table>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>">
		<?php wp_nonce_field( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>

		<h2><?php esc_html_e( 'Tools', 'nakedcat-staging-scrambler' ); ?></h2>
		<p><?php esc_html_e( 'The tools on a red background change data for good and cannot be undone. They need a dry run first, the address typed below and a confirmed backup. All the other tools can be undone with Restore.', 'nakedcat-staging-scrambler' ); ?></p>
		<table class="widefat nakedcat-staging-scrambler-tools">
			<tbody>
			<?php foreach ( $nss_tools as $nss_id => $nss_tool ) : ?>
				<?php $nss_unavailable = $nss_tool->unavailable_reason(); ?>
				<tr<?php echo $nss_tool->reversible() ? '' : ' style="background:#fcf0f1"'; ?>>
					<th scope="row" style="width:28%">
						<label class="nss-tool-label">
							<input type="checkbox" name="nakedcat_staging_scrambler[tools][<?php echo esc_attr( $nss_id ); ?>]" value="1" <?php checked( in_array( $nss_id, $nss_selected, true ) && '' === $nss_unavailable ); ?> <?php disabled( '' !== $nss_unavailable ); ?>>
							<strong><?php echo esc_html( $nss_tool->label() ); ?></strong>
						</label>
						<code class="nss-tool-id" title="<?php esc_attr_e( 'Its name in WP-CLI', 'nakedcat-staging-scrambler' ); ?>"><?php echo esc_html( $nss_id ); ?></code>
					</th>
					<td>
						<p><?php echo esc_html( $nss_tool->description() ); ?></p>
						<?php if ( '' !== $nss_tool->warning() ) : ?>
							<p style="color:#d63638"><strong><?php echo esc_html( $nss_tool->warning() ); ?></strong></p>
						<?php endif; ?>
						<?php if ( '' !== $nss_unavailable ) : ?>
							<p><em><?php echo esc_html( $nss_unavailable ); ?></em></p>
						<?php else : ?>
							<p><em><?php echo esc_html( __( 'Now:', 'nakedcat-staging-scrambler' ) . ' ' . $nss_tool->status() ); ?></em></p>
							<?php $nss_tool->render_options(); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2 id="nss-confirm"><?php esc_html_e( 'Confirm', 'nakedcat-staging-scrambler' ); ?></h2>
		<?php if ( Environment::looks_like_live_address() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This copy\'s address looks like a live website\'s address (a domain with no subdomain). Make sure this is the staging copy.', 'nakedcat-staging-scrambler' ); ?></p></div>
		<?php endif; ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="nss-production-url"><?php esc_html_e( 'Production address', 'nakedcat-staging-scrambler' ); ?></label></th>
				<td>
					<input type="text" class="regular-text code" id="nss-production-url" name="nakedcat_staging_scrambler[production_url]" value="<?php echo esc_attr( $nss_production ); ?>" placeholder="example.com">
					<p class="description"><?php esc_html_e( 'The address of the live website this copy was made from. Requests from this copy to it are blocked, and if this database is later used at that address, the tools refuse to run there.', 'nakedcat-staging-scrambler' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="nss-confirm-url"><?php esc_html_e( 'This copy\'s address', 'nakedcat-staging-scrambler' ); ?></label></th>
				<td>
					<input type="text" class="regular-text code" id="nss-confirm-url" name="nakedcat_staging_scrambler[confirm_url]" value="" autocomplete="off">
					<p class="description">
						<?php
						printf(
							/* translators: 1: this copy's address, 2: copy button */
							esc_html__( 'Type %1$s %2$s to confirm this is the staging copy. If the database is later used at another address, the guards stop and ask for this again.', 'nakedcat-staging-scrambler' ),
							'<code>' . esc_html( Environment::current_address() ) . '</code>',
							$this->copy_button( Environment::current_address(), false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in copy_button().
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Backup', 'nakedcat-staging-scrambler' ); ?></th>
				<td>
					<label><input type="checkbox" name="nakedcat_staging_scrambler[backup_confirmed]" value="1"> <?php esc_html_e( 'A backup of this copy exists. Needed for the tools that cannot be undone.', 'nakedcat-staging-scrambler' ); ?></label>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" name="do" value="dry_run" class="button"><?php esc_html_e( 'Dry run', 'nakedcat-staging-scrambler' ); ?></button>
			<button type="submit" name="do" value="run" class="button button-primary" <?php disabled( '' !== $nss_refusal || $nss_running ); ?>><?php esc_html_e( 'Run', 'nakedcat-staging-scrambler' ); ?></button>
		</p>
	</form>

	<h2><?php esc_html_e( 'Restore', 'nakedcat-staging-scrambler' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>">
		<?php wp_nonce_field( \NakedCatPlugins\Staging_Scrambler\Admin::PAGE ); ?>
		<p><?php esc_html_e( 'Switches every tool off, activates the plugins that were deactivated and removes the wp-config.php lines. Email, payments and scheduled tasks then act on the outside world again.', 'nakedcat-staging-scrambler' ); ?></p>
		<p><label><input type="checkbox" name="nakedcat_staging_scrambler[restore_confirmed]" value="1"> <?php esc_html_e( 'I understand that this copy will reach customers and services again.', 'nakedcat-staging-scrambler' ); ?></label></p>
		<p><button type="submit" name="do" value="restore" class="button"><?php esc_html_e( 'Restore', 'nakedcat-staging-scrambler' ); ?></button></p>
	</form>

	<h2><?php esc_html_e( 'Blocked email', 'nakedcat-staging-scrambler' ); ?></h2>
	<?php if ( '' !== Block_Email::wp_mail_replaced_by() ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s: file */
			echo esc_html( sprintf( __( 'wp_mail() is replaced by %s. Messages it sends through PHPMailer are stopped, but anything it sends another way is not.', 'nakedcat-staging-scrambler' ), Block_Email::wp_mail_replaced_by() ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( ! $nss_mail_log ) : ?>
		<p><?php esc_html_e( 'No email blocked yet.', 'nakedcat-staging-scrambler' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Date', 'nakedcat-staging-scrambler' ); ?></th><th><?php esc_html_e( 'To', 'nakedcat-staging-scrambler' ); ?></th><th><?php esc_html_e( 'Subject', 'nakedcat-staging-scrambler' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( array_slice( $nss_mail_log, 0, 20 ) as $nss_mail ) : ?>
				<tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i', $nss_mail['time'] ) ); ?></td><td><?php echo esc_html( $nss_mail['to'] ); ?></td><td><?php echo esc_html( $nss_mail['subject'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Blocked outside requests', 'nakedcat-staging-scrambler' ); ?></h2>
	<?php if ( ! $nss_out_log ) : ?>
		<p><?php esc_html_e( 'No outside request blocked yet.', 'nakedcat-staging-scrambler' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Date', 'nakedcat-staging-scrambler' ); ?></th><th><?php esc_html_e( 'Method', 'nakedcat-staging-scrambler' ); ?></th><th><?php esc_html_e( 'Host', 'nakedcat-staging-scrambler' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( array_slice( $nss_out_log, 0, 20 ) as $nss_request ) : ?>
				<tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i', $nss_request['time'] ) ); ?></td><td><?php echo esc_html( $nss_request['method'] ); ?></td><td><?php echo esc_html( '' !== $nss_request['host'] ? $nss_request['host'] : '-' ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<script>
		document.querySelectorAll( '.nss-copy' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				navigator.clipboard.writeText( button.dataset.copy ).then( function () {
					var label = button.querySelector( '.screen-reader-text' );
					button.querySelector( '.dashicons' ).className = 'dashicons dashicons-yes';
					label.textContent = <?php echo wp_json_encode( __( 'Copied', 'nakedcat-staging-scrambler' ) ); ?>;
					setTimeout( function () {
						button.querySelector( '.dashicons' ).className = 'dashicons dashicons-admin-page';
					}, 1500 );
				} );
			} );
		} );
	</script>

	<?php if ( $nss_history ) : ?>
		<h2><?php esc_html_e( 'History', 'nakedcat-staging-scrambler' ); ?></h2>
		<table class="widefat striped">
			<tbody>
			<?php foreach ( array_slice( $nss_history, 0, 10 ) as $nss_entry ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $nss_entry['time'] ) ); ?></td>
					<td>
						<?php
						$nss_actions = array(
							'run'      => __( 'Run', 'nakedcat-staging-scrambler' ),
							'restore'  => __( 'Restore', 'nakedcat-staging-scrambler' ),
							'scramble' => __( 'Scrambling finished', 'nakedcat-staging-scrambler' ),
						);
						echo esc_html( isset( $nss_actions[ $nss_entry['action'] ] ) ? $nss_actions[ $nss_entry['action'] ] : $nss_entry['action'] );
						?>
					</td>
					<td><?php echo esc_html( $nss_entry['source'] . ( '' !== $nss_entry['user'] ? ', ' . $nss_entry['user'] : '' ) ); ?></td>
					<td><?php echo esc_html( implode( ', ', array_keys( (array) $nss_entry['results'] ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
