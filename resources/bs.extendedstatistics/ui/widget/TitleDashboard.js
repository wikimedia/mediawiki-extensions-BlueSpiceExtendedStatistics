bs.util.registerNamespace( 'bs.extendedstatistics.ui.widget' );

bs.extendedstatistics.ui.widget.TitleDashboard = function () {
	bs.extendedstatistics.ui.widget.TitleDashboard.super.call( this );

	require( './WeeklyStatisticsWidget.js' );
	require( './TimeRangePickerWidget.js' );

	this.addHeader();

	this.addViewsStatistics();

	// this.addEditsStatistics();

	// this.addLinksGraph();
};

OO.inheritClass( bs.extendedstatistics.ui.widget.TitleDashboard, OO.ui.Widget );

bs.extendedstatistics.ui.widget.TitleDashboard.prototype.addHeader = function () {
	const header = mw.config.get( 'bsgExtendedStatisticsTitleHeader' ) || {};
	const formatValue = ( value ) => ( value === undefined || value === null ? '-' : value );

	const $header = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-header' );

	const $viewsCol = $( '<div>' )
		.addClass( 'bs-extendedstatistics-dashboard-header-col' )
		.append(
			$( '<span>' ).text( mw.msg( 'bs-statistics-title-dashboard-header-views' ) ),
			$( '<span>' ).text( formatValue( header.views ) )
		);

	const $editsCol = $( '<div>' )
		.addClass( 'bs-extendedstatistics-dashboard-header-col' )
		.append(
			$( '<span>' ).text( mw.msg( 'bs-statistics-title-dashboard-header-edits' ) ),
			$( '<span>' ).text( formatValue( header.edits ) )
		);

	$header.append(
		$viewsCol,
		$editsCol
	);

	this.$element.append( $header );
};

bs.extendedstatistics.ui.widget.TitleDashboard.prototype.addViewsStatistics = function () {
	const $wrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-title-dashboard-views-statistics-wrapper' );

	const weeklyStats = mw.config.get( 'bsgExtendedStatisticsTitleWeeklyStats' ) || {};
	const views = weeklyStats.views || { lastWeek: 0, previousWeek: 0 };

	const weeklyViewsWidget = new bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget( {
		lastWeekAmount: views.lastWeek,
		previousWeekAmount: views.previousWeek,

		widgetType: 'views',

		threshold: 0
	} );

	$wrapper.append(
		$( '<div>' ).append(
			weeklyViewsWidget.$element
		)
	);

	this.$element.append( $wrapper );
};

bs.extendedstatistics.ui.widget.TitleDashboard.prototype.addEditsStatistics = function () {
	// Pages statistics
	const $editStatisticsWrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-title-dashboard-edit-statistics-wrapper' );

	$editStatisticsWrapper.append(
		$( '<div>' ).append(
			$( '<p>' ).text(
				'Number of edits'
			),
			$( '<p>' ).text(
				mw.msg( 'bs-statistics-dashboard-time-period-span-month' )
			).addClass( 'bs-extendedstatistics-dashboard-time-period-span' ),
			$( '<iframe>' )
				.attr( 'src', 'http://localhost:3000/d-solo/4247c6d3-2c72-4fff-b07d-59ba8ba43c1c/new-dashboard?orgId=1&from=1754580236055&to=1754601836055&timezone=browser&tab=queries&showCategory=Standard%20options&theme=light&panelId=1&__feature.dashboardSceneSolo=true' )
		),
		$( '<div>' ).append(
			$( '<p>' ).text(
				'Editing activity'
			),
			$( '<iframe>' )
				.attr( 'src', 'http://localhost:3000/d-solo/4247c6d3-2c72-4fff-b07d-59ba8ba43c1c/new-dashboard?orgId=1&from=1754580236055&to=1754601836055&timezone=browser&tab=queries&showCategory=Standard%20options&theme=light&panelId=1&__feature.dashboardSceneSolo=true' )
		)
	);

	this.$element.append( $editStatisticsWrapper );
};

bs.extendedstatistics.ui.widget.TitleDashboard.prototype.addLinksGraph = function () {

};
