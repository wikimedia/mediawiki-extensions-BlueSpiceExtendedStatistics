( function ( $, bs ) {

	$( () => {
		// Display either general "statistics dashboard" widget, or more specific "title dashboard" widget,
		// depending on CSS ID coming from backend.
		const $statisticsDashboard = $( '#bs-statistics-dashboard' );
		if ( $statisticsDashboard.length === 0 ) {
			const $titleDashboard = $( '#bs-statistics-title-dashboard' );
			if ( $titleDashboard.length > 0 ) {
				require( './bs.extendedstatistics/ui/widget/TitleDashboard.js' );

				// Show widget
				const widget = new bs.extendedstatistics.ui.widget.TitleDashboard();

				$titleDashboard.append( widget.$element );
			}
		} else {
			require( './bs.extendedstatistics/ui/widget/StatisticsDashboard.js' );

			// Show widget
			const widget = new bs.extendedstatistics.ui.widget.StatisticsDashboard();

			$statisticsDashboard.append( widget.$element );
		}
	} );

}( jQuery, blueSpice ) );
