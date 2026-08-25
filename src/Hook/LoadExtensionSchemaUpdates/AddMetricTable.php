<?php

namespace BlueSpice\ExtendedStatistics\Hook\LoadExtensionSchemaUpdates;

use BlueSpice\Hook\LoadExtensionSchemaUpdates;

class AddMetricTable extends LoadExtensionSchemaUpdates {

	/**
	 * @inheritDoc
	 */
	protected function doProcess() {
		$dbType = $this->updater->getDB()->getType();
		$dir = dirname( dirname( dirname( __DIR__ ) ) );

		$this->updater->addExtensionTable(
			'bs_statistics_metric',
			"$dir/maintenance/db/sql/$dbType/bs_statistics_metric-generated.sql"
		);

		return true;
	}
}
