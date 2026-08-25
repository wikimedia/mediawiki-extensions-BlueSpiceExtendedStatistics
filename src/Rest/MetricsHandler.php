<?php

namespace BlueSpice\ExtendedStatistics\Rest;

use BlueSpice\ExtendedStatistics\Metrics\MetricStore;
use DateTimeImmutable;
use DateTimeZone;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Rest\HttpException;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Serves the collected daily metrics as flat JSON rows
 */
class MetricsHandler extends SimpleHandler {

	private const DEFAULT_FROM = '-30d';

	/**
	 * @param MetricStore $store
	 * @param ConfigFactory $configFactory
	 */
	public function __construct(
		private readonly MetricStore $store,
		private readonly ConfigFactory $configFactory
	) {
	}

	/**
	 * @return Response
	 * @throws HttpException
	 */
	public function execute() {
		$this->assertValidApiKey();

		$params = $this->getValidatedParams();
		$from = $this->parseDate( $params['from'] ?: self::DEFAULT_FROM );
		$to = $this->parseDate( $params['to'] ?: 'today' );

		return $this->getResponseFactory()->createJson( $this->store->query(
			$from,
			$to,
			$params['metric'],
			$params['dimensionType'],
			$params['dimensionId'],
			$params['latest']
		) );
	}

	/**
	 * @throws HttpException
	 */
	private function assertValidApiKey(): void {
		$expected = (string)$this->configFactory->makeConfig( 'bsg' )->get( 'StatisticsApiKey' );
		$provided = '';
		$header = trim( $this->getRequest()->getHeaderLine( 'Authorization' ) );
		if ( preg_match( '/^ApiKey\s+(\S+)$/i', $header, $matches ) ) {
			$provided = $matches[1];
		}

		if ( $expected === '' || $provided === '' || !hash_equals( $expected, $provided ) ) {
			throw new HttpException( 'Invalid or missing API key', 401 );
		}
	}

	/**
	 * @param string $date Day as 'Y-m-d', 'today' or an offset like '-7d'
	 * @return string
	 * @throws HttpException
	 */
	private function parseDate( string $date ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return $date;
		}

		if ( preg_match( '/^-(\d+)d$/', $date, $matches ) ) {
			$expression = '-' . $matches[1] . ' days';
		} elseif ( $date === 'today' ) {
			$expression = 'today';
		} else {
			throw new HttpException(
				"Invalid date '$date', expected 'Y-m-d', 'today' or an offset like '-7d'", 400
			);
		}

		$timezone = new DateTimeZone( date_default_timezone_get() );
		return ( new DateTimeImmutable( $expression, $timezone ) )->format( 'Y-m-d' );
	}

	/**
	 * @inheritDoc
	 */
	public function getParamSettings() {
		return [
			'from' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'to' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'metric' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_ISMULTI => true,
				ParamValidator::PARAM_DEFAULT => '',
			],
			'dimensionType' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => false,
			],
			'dimensionId' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => false,
			],
			'latest' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_DEFAULT => false,
			],
		];
	}

	/**
	 * @inheritDoc
	 * Access is granted by the static API key only
	 */
	public function needsReadAccess() {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function needsWriteAccess() {
		return false;
	}
}
