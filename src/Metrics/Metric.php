<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

/**
 * Single, flat metric value for one day, optionally broken down by a dimension
 * (namespace, page, category, ...). Metrics are stored in the statistics database
 * in a shape that can be queried without further aggregation logic.
 */
class Metric {

	public const DIMENSION_NONE = '';
	public const DIMENSION_NAMESPACE = 'namespace';
	public const DIMENSION_PAGE = 'page';
	public const DIMENSION_CATEGORY = 'category';

	/**
	 * @param string $key
	 * @param int $value
	 * @param string $dimensionType
	 * @param string $dimensionId
	 * @param string $dimensionLabel
	 */
	public function __construct(
		private readonly string $key,
		private readonly int $value,
		private readonly string $dimensionType = self::DIMENSION_NONE,
		private readonly string $dimensionId = '',
		private readonly string $dimensionLabel = ''
	) {
	}

	/**
	 * @return string
	 */
	public function getKey(): string {
		return $this->key;
	}

	/**
	 * @return int
	 */
	public function getValue(): int {
		return $this->value;
	}

	/**
	 * @return string
	 */
	public function getDimensionType(): string {
		return $this->dimensionType;
	}

	/**
	 * @return string
	 */
	public function getDimensionId(): string {
		return $this->dimensionId;
	}

	/**
	 * @return string
	 */
	public function getDimensionLabel(): string {
		return $this->dimensionLabel;
	}
}
