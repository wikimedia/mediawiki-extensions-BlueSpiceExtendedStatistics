<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A day in the timezone of the wiki, together with its boundaries as UTC timestamps,
 * because MediaWiki stores all timestamps in UTC.
 */
class CollectionDay {

	/**
	 * @param string $date
	 * @param string $from
	 * @param string $to
	 */
	private function __construct(
		private readonly string $date,
		private readonly string $from,
		private readonly string $to
	) {
	}

	/**
	 * The previous day, which is complete as soon as the local date has changed
	 *
	 * @param DateTimeZone $timezone Timezone of the wiki
	 * @return static
	 */
	public static function newLastCompleteDay( DateTimeZone $timezone ) {
		$start = new DateTimeImmutable( 'yesterday', $timezone );
		$utc = new DateTimeZone( 'UTC' );

		return new static(
			$start->format( 'Y-m-d' ),
			$start->setTimezone( $utc )->format( 'YmdHis' ),
			$start->modify( '+1 day -1 second' )->setTimezone( $utc )->format( 'YmdHis' )
		);
	}

	/**
	 * @return string Date (Y-m-d) in the timezone of the wiki
	 */
	public function getDate(): string {
		return $this->date;
	}

	/**
	 * @return string MediaWiki timestamp of the first second of the day, in UTC
	 */
	public function getFrom(): string {
		return $this->from;
	}

	/**
	 * @return string MediaWiki timestamp of the last second of the day, in UTC
	 */
	public function getTo(): string {
		return $this->to;
	}
}
