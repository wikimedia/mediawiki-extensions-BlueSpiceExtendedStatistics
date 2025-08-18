<?php

namespace BlueSpice\ExtendedStatistics\Rest;

use BlueSpice\ExtendedStatistics\Payload\StatisticsPayloadProvider;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\User\UserFactory;
use MWStake\MediaWiki\Component\JWT\KeyManager;
use MWStake\MediaWiki\Component\JWT\TokenService;

/**
 * REST endpoint that mints a fresh JWT for the authenticated user,
 * so the frontend can embed it in the iframe URLs of the dashboard panels (currently Grafana).
 *
 * Route: GET /bs-extendedstatistics/v1/jwt
 */
class JwtEndpoint extends SimpleHandler {

	/**
	 * @param PermissionManager $permissionManager
	 * @param UserFactory $userFactory
	 * @param KeyManager $keyManager
	 * @param TokenService $tokenService
	 */
	public function __construct(
		private readonly PermissionManager $permissionManager,
		private readonly UserFactory $userFactory,
		private readonly KeyManager $keyManager,
		private readonly TokenService $tokenService
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function run() {
		$user = $this->getAuthority()->getUser();

		if ( !$user->isRegistered() ) {
			return $this->getResponseFactory()->createHttpError(
				401,
				[ 'message' => 'Authentication required' ]
			);
		}

		if ( !$this->permissionManager->userHasRight( $user, 'edit' ) ) {
			return $this->getResponseFactory()->createHttpError(
				403,
				[ 'message' => 'Insufficient permissions' ]
			);
		}

		if ( !$this->keyManager->isConfigured() ) {
			return $this->getResponseFactory()->createHttpError(
				404,
				[ 'message' => 'JWT signing is not configured' ]
			);
		}

		$userObj = $this->userFactory->newFromAuthority( $this->getAuthority() );
		$token = $this->tokenService->mintForProfile( StatisticsPayloadProvider::PROFILE_NAME, $userObj );

		$response = $this->getResponseFactory()->createJson( [
			'token' => $token,
		] );
		$response->setHeader( 'Cache-Control', 'private, no-store' );

		return $response;
	}

	/**
	 * @inheritDoc
	 */
	public function needsReadAccess(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function needsWriteAccess(): bool {
		return false;
	}
}
