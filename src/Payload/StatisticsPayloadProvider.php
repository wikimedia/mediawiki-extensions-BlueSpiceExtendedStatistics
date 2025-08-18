<?php

namespace BlueSpice\ExtendedStatistics\Payload;

use MediaWiki\User\User;
use MediaWiki\WikiMap\WikiMap;
use MWStake\MediaWiki\Component\JWT\IPayloadProvider;

/**
 * JWT payload provider for the statistics dashboard.
 *
 * The token logs the user into the dashboard service, which is currently Grafana.
 * It only identifies the user. The dashboard service passes that identity back to the
 * metrics REST endpoint, which filters the data by the read permissions of the user,
 * see MetricsHandler.
 */
class StatisticsPayloadProvider implements IPayloadProvider {

	/**
	 * Name of the JWT profile this provider is registered for
	 */
	public const PROFILE_NAME = 'statistics-dashboard';

	private ?int $ttl;

	/**
	 * @param int|null $ttl
	 */
	public function __construct(
		?int $ttl = null
	) {
		$this->ttl = $ttl;
	}

	/** @inheritDoc */
	public function getClaims( User $user ): array {
		return [
			// Becomes the login in the dashboard service, which passes it back as "dashboardUser".
			// User ID instead of name, because Grafana (the current dashboard service) lowercases logins.
			'sub' => $user->getId() . '@' . WikiMap::getCurrentWikiId(),
		];
	}

	/** @inheritDoc */
	public function getTtl(): ?int {
		return $this->ttl;
	}
}
