<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Psr\Log\NullLogger as PsrNullLogger;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;

trait RecordsMessagesTrait {
	protected AdminNotices $notices;

	protected array $logged = array();

	#[Before]
	protected function record_messages(): void {
		$this->notices = new AdminNotices( new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX ), new PsrNullLogger() );
		add_filter( 'woocommerce_logger_log_message', array( $this, 'record_message' ), 10, 3 );
	}

	#[After]
	protected function stop_recording_messages(): void {
		remove_filter( 'woocommerce_logger_log_message', array( $this, 'record_message' ) );
		$this->remove_notices();
	}

	// WooCommerce filters a message once for each of its log handlers, so the record is keyed by message, and does not write one returned as null.
	public function record_message( mixed $message, string $level, array $context ): mixed {
		if ( Plugin::SLUG !== ( $context['source'] ?? null ) ) {
			return $message;
		}

		$this->logged[ $message ] = $level;
		return null;
	}

	protected function get_messages(): array {
		return \array_map( static fn ( Notice $notice ): string => $notice->message, \array_values( $this->notices->get_notices( NoticeScope::User, 1 ) ) );
	}

	protected function remove_notices(): void {
		foreach ( $this->notices->get_notices( NoticeScope::User, 1 ) as $notice ) {
			$this->notices->remove( $notice->id, NoticeScope::User, 1 );
		}
	}
}
