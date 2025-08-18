bs.util.registerNamespace( 'bs.extendedstatistics.ui.widget' );

bs.extendedstatistics.ui.widget.StatisticsDashboard = function () {
	bs.extendedstatistics.ui.widget.StatisticsDashboard.super.call( this );

	require( './DashboardPanel.js' );
	require( './WeeklyStatisticsWidget.js' );
	require( './TimeRangePickerWidget.js' );

	this.panelsConfig = mw.config.get(
		'bsgExtendedStatisticsPanels'
	) || {};

	this.panels = [];

	this.addHeader();

	this.addWeeklyStatistics();
	this.addTopViewsStatistics();

	this.addWikiContentStatistics();
};

OO.inheritClass( bs.extendedstatistics.ui.widget.StatisticsDashboard, OO.ui.Widget );

bs.extendedstatistics.ui.widget.StatisticsDashboard.prototype.addHeader = function () {
	const header = mw.config.get( 'bsgExtendedStatisticsHeader' ) || {};
	const formatValue = ( value ) => ( value === undefined || value === null ? '-' : value );

	const $header = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-header' );

	const $namespacesCol = $( '<div>' )
		.addClass( 'bs-extendedstatistics-dashboard-header-col' )
		.append(
			$( '<span>' ).text( mw.msg( 'bs-statistics-dashboard-header-namespaces' ) ),
			$( '<span>' ).text( formatValue( header.namespaces ) )
		);

	const $pagesCol = $( '<div>' )
		.addClass( 'bs-extendedstatistics-dashboard-header-col' )
		.append(
			$( '<span>' ).text( mw.msg( 'bs-statistics-dashboard-header-pages' ) ),
			$( '<span>' ).text( formatValue( header.pages ) )
		);

	const $usersCol = $( '<div>' )
		.addClass( 'bs-extendedstatistics-dashboard-header-col' )
		.append(
			$( '<span>' ).text( mw.msg( 'bs-statistics-dashboard-header-users' ) ),
			$( '<span>' ).text( formatValue( header.users ) )
		);

	$header.append(
		$namespacesCol,
		$pagesCol,
		$usersCol
	);

	this.$element.append( $header );
};

bs.extendedstatistics.ui.widget.StatisticsDashboard.prototype.addWeeklyStatistics = function () {
	const weeklyStats = mw.config.get( 'bsgExtendedStatisticsWeeklyStats' ) || {};
	const views = weeklyStats.views || { lastWeek: 0, previousWeek: 0 };
	const edits = weeklyStats.edits || { lastWeek: 0, previousWeek: 0 };

	const $weeklyStatisticsWrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-weekly-statistics-wrapper' );

	const weeklyEditsWidget = new bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget( {
		lastWeekAmount: edits.lastWeek,
		previousWeekAmount: edits.previousWeek,

		widgetType: 'edits',

		threshold: 0
	} );

	const weeklyViewsWidget = new bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget( {
		lastWeekAmount: views.lastWeek,
		previousWeekAmount: views.previousWeek,

		widgetType: 'views',

		threshold: 0
	} );

	$weeklyStatisticsWrapper.append(
		weeklyViewsWidget.$element,
		weeklyEditsWidget.$element
	);

	this.$element.append( $weeklyStatisticsWrapper );
};

bs.extendedstatistics.ui.widget.StatisticsDashboard.prototype.addTopViewsStatistics = function () {
	// Add time range picker
	this.timePicker = new bs.extendedstatistics.ui.widget.TimeRangePickerWidget();
	this.timePicker.on(
		'timeRangeChange',
		( itemData ) => {
			this.panels.forEach( ( item ) => item.updateTimeRange( itemData ) );
		}
	);

	this.$element.append(
		this.timePicker.$element
	);

	const $firstRowWrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-most-viewed-list-wrapper' );

	const mostViewedPagesPanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.most_viewed_pages || {}
	);
	const mostViewedNamespacesPanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.most_viewed_namespaces || {}
	);

	this.panels.push( mostViewedPagesPanel );
	this.panels.push( mostViewedNamespacesPanel );

	$firstRowWrapper.append(
		mostViewedPagesPanel.$element,
		mostViewedNamespacesPanel.$element
	);

	const $secondRowWrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-most-viewed-list-wrapper' );

	const mostViewedCategoriesPanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.most_viewed_categories || {}
	);

	this.panels.push( mostViewedCategoriesPanel );

	$secondRowWrapper.append(
		mostViewedCategoriesPanel.$element
	);

	this.$element.append(
		$firstRowWrapper,
		$secondRowWrapper
	);
};

bs.extendedstatistics.ui.widget.StatisticsDashboard.prototype.addWikiContentStatistics = function () {
	const $contentStatisticsWrapper = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-content-statistics-wrapper' );

	$contentStatisticsWrapper.append(
		$( '<h2>' ).text(
			mw.msg( 'bs-statistics-dashboard-content-statistics-heading' )
		)
	);

	// Pages statistics
	const $pagesStatisticsSection = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-content-statistics-section' );

	const pagesPerNamespacePanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.pages_per_namespace || {}
	);

	const namespaceViewsPanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.namespace_views || {}
	);

	this.panels.push( pagesPerNamespacePanel );
	this.panels.push( namespaceViewsPanel );

	$pagesStatisticsSection.append(
		pagesPerNamespacePanel.$element,
		namespaceViewsPanel.$element
	);

	// New pages statistics
	const $newPagesStatisticsSection = $( '<div>' ).addClass( 'bs-extendedstatistics-dashboard-content-statistics-section' );

	const newPagesPerNamespacePanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.new_pages_per_namespace || {}
	);

	this.panels.push( newPagesPerNamespacePanel );

	const pagesInCategoriesPanel = new bs.extendedstatistics.ui.widget.DashboardPanel(
		this.panelsConfig.pages_in_categories || {}
	);

	this.panels.push( pagesInCategoriesPanel );

	$newPagesStatisticsSection.append(
		newPagesPerNamespacePanel.$element,
		pagesInCategoriesPanel.$element
	);

	$contentStatisticsWrapper.append(
		$pagesStatisticsSection,
		$newPagesStatisticsSection
	);

	this.$element.append( $contentStatisticsWrapper );
};
