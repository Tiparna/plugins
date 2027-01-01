<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

// Each email as the plugin and WooCommerce hand it to WordPress, by the id of its kind, with the contents of its files, since a file is gone once its email went out.
trait RecordsEmailsTrait {
	protected array $emails = array();

	#[Before]
	protected function start_recording_emails(): void {
		add_filter( 'pre_option_woocommerce_feature_email_improvements_enabled', array( $this, 'choose_design' ) );
		add_filter( 'pre_wp_mail', array( $this, 'record_email' ), 10, 2 );
		add_action( 'woocommerce_email_sent', array( $this, 'name_email' ), 10, 2 );
	}

	#[After]
	protected function stop_recording_emails(): void {
		remove_filter( 'pre_option_woocommerce_feature_email_improvements_enabled', array( $this, 'choose_design' ) );
		remove_filter( 'pre_wp_mail', array( $this, 'record_email' ) );
		remove_action( 'woocommerce_email_sent', array( $this, 'name_email' ) );
	}

	// WooCommerce turns its new design on with the first admin page of a new shop, which the random order of the tests moves.
	public function choose_design(): string {
		return 'yes';
	}

	public function record_email( mixed $sent, array $email ): bool {
		$email['files'] = \array_map( 'file_get_contents', $email['attachments'] );
		$this->emails[] = $email;
		return true;
	}

	public function name_email( bool $sent, string $id ): void {
		$this->emails[ \array_key_last( $this->emails ) ]['id'] = $id;
	}

	// Who got which kinds of email since the last call.
	protected function take_emails(): array {
		$emails       = \array_map( static fn ( array $email ): array => array( $email['id'] ?? '', $email['to'] ), $this->emails );
		$this->emails = array();
		return $emails;
	}
}
