<?php

namespace BlueSpice\ExtendedStatistics\HookHandler;

use BlueSpice\Discovery\Hook\BlueSpiceDiscoveryTemplateDataProviderAfterInit;
use BlueSpice\Discovery\ITemplateDataProvider;

class RemoveRelatedWorkflowsAction implements BlueSpiceDiscoveryTemplateDataProviderAfterInit {

	/**
	 * @param ITemplateDataProvider $registry
	 * @return void
	 */
	public function onBlueSpiceDiscoveryTemplateDataProviderAfterInit( $registry ): void {
		// Depending on hook handler order, Workflows may already have moved the link
		// from "actioncollection/actions" to "actioncollection/toolbox"
		$registry->delete( 'actioncollection/actions', 'ca-wf_view_for_page' );
		$registry->delete( 'actioncollection/toolbox', 'ca-wf_view_for_page' );
		$registry->delete( 'panel/toolbox', 'ca-wf_view_for_page' );
	}
}
