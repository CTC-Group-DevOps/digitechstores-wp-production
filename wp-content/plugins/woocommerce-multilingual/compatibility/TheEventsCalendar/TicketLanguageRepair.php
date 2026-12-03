<?php

namespace WCML\Compatibility\TheEventsCalendar;

class TicketLanguageRepair {

	const TICKET_POST_TYPES = [
		'_tribe_rsvp_for_event'       => 'tribe_rsvp_tickets',
		'_tribe_tpp_for_event'        => 'tribe_tpp_tickets',
		'_tec_tickets_commerce_event' => 'tec_tc_ticket',
		'_tribe_wooticket_for_event'  => 'product',
		'_tribe_eddticket_for_event'  => 'download',
	];

	private $wpdb;

	private $sitepress;

	public function __construct( \wpdb $wpdb, \SitePress $sitepress ) {
		$this->wpdb      = $wpdb;
		$this->sitepress = $sitepress;
	}

	public function run(): int {
		$repaired = 0;

		foreach ( self::TICKET_POST_TYPES as $metaKey => $postType ) {
			if ( ! $this->sitepress->is_translated_post_type( $postType ) ) {
				continue;
			}

			$elementType = 'post_' . $postType;

			foreach ( $this->getTicketsToRepair( $metaKey, $elementType ) as $row ) {
				$this->sitepress->set_element_language_details( (int) $row->ticket_id, $elementType, (int) $row->trid, $row->post_language );
				$repaired++;
			}
		}

		return $repaired;
	}

	private function getTicketsToRepair( string $metaKey, string $elementType ): array {
		$wpdb = $this->wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT DISTINCT ticket.element_id AS ticket_id, ticket.trid, post.language_code AS post_language
				FROM {$wpdb->postmeta} link
				INNER JOIN {$wpdb->prefix}icl_translations ticket
					ON ticket.element_id = link.post_id
					AND ticket.element_type = %s
				INNER JOIN {$wpdb->posts} linked
					ON linked.ID = link.meta_value
				INNER JOIN {$wpdb->prefix}icl_translations post
					ON post.element_id = linked.ID
					AND post.element_type = CONCAT( 'post_', linked.post_type )
				WHERE link.meta_key = %s
					AND ticket.language_code <> post.language_code
					AND NOT EXISTS (
						SELECT 1 FROM {$wpdb->prefix}icl_translations other
						WHERE other.trid = ticket.trid
							AND other.translation_id <> ticket.translation_id
					)
				",
				$elementType,
				$metaKey
			)
		);
	}
}
