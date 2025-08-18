bs.util.registerNamespace( 'bs.extendedstatistics.ui.widget' );

bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget = function ( cfg ) {
	bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget.super.call( this );

	cfg = cfg || {};

	this.lastWeekAmount = cfg.lastWeekAmount || 0;
	this.previousWeekAmount = cfg.previousWeekAmount || 0;

	// Threshold which is used for calculation if weekly tendency is consistent or not.
	// Threshold also can be "0", for exact match to be named "consistent tendency".
	// By default, it's "5", so weekly tendency will be claimed as consistent even with difference in
	// 5 views/edits between previous and last weeks.
	this.threshold = typeof cfg.threshold === 'number' ? cfg.threshold : 5;

	// Two possible options for now, "views" or "edits".
	// Passed via config.
	this.widgetType = cfg.widgetType || 'views';

	// Three possible options: "asc", "desc", "eq".
	// Calculated "on fly", depending on specified previous and last week amount of edit/views.
	this.weeklyTendency = 'eq';

	// To calculate tendency of weekly progress, get difference between last and previous week.
	const diff = this.previousWeekAmount - this.lastWeekAmount;

	if ( Math.abs( diff ) <= this.threshold ) {
		// tendency stays 'eq' (default)
	} else if ( diff > 0 ) {
		this.weeklyTendency = 'desc';
	} else {
		this.weeklyTendency = 'asc';
	}

	this.addElements();

	this.$element.addClass( 'bs-extendedstatistics-weekly-statistics' );
};

OO.inheritClass( bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget, OO.ui.Widget );

bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget.prototype.addElements = function () {
	const $widgetHeading = $( '<div>' ).addClass( 'bs-extendedstatistics-weekly-statistics-heading' );
	$widgetHeading.append(
		this.makeIcon(),
		this.makeHeading()
	);

	const $widgetContent = this.makeContent();

	this.$element.append(
		$widgetHeading,
		$widgetContent
	);
};

bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget.prototype.makeIcon = function () {
	const icon = new OO.ui.IconWidget( {
		icon: 'arrowNext'
	} );

	const $wrapper = $( '<span>' ).addClass( 'bs-extendedstatistics-weekly-tendency-icon-wrapper' );
	// The following classes are used here:
	// * bs-extendedstatistics-weekly-tendency-asc
	// * bs-extendedstatistics-weekly-tendency-desc
	// * bs-extendedstatistics-weekly-tendency-eq
	$wrapper.addClass( 'bs-extendedstatistics-weekly-tendency-' + this.weeklyTendency );
	$wrapper.append( icon.$element );

	return $wrapper;
};

bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget.prototype.makeHeading = function () {
	// The following messages are used here:
	// * bs-statistics-dashboard-weekly-statistics-heading-asc-edits
	// * bs-statistics-dashboard-weekly-statistics-heading-desc-edits
	// * bs-statistics-dashboard-weekly-statistics-heading-eq-edits
	// * bs-statistics-dashboard-weekly-statistics-heading-asc-views
	// * bs-statistics-dashboard-weekly-statistics-heading-desc-views
	// * bs-statistics-dashboard-weekly-statistics-heading-eq-views
	const headingMsg =
		'bs-statistics-dashboard-weekly-statistics-heading' +
		'-' + this.weeklyTendency +
		'-' + this.widgetType;

	return $( '<p>' ).text( mw.msg( headingMsg ) );
};

bs.extendedstatistics.ui.widget.WeeklyStatisticsWidget.prototype.makeContent = function () {
	const $widgetContent = $( '<div>' ).addClass( 'bs-extendedstatistics-weekly-statistics-content' );

	// The following messages are used here:
	// * bs-statistics-dashboard-weekly-statistics-last-week-edits
	// * bs-statistics-dashboard-weekly-statistics-last-week-views
	const lastWeekMsg =
		'bs-statistics-dashboard-weekly-statistics-last-week' +
		'-' + this.widgetType;

	// The following messages are used here:
	// * bs-statistics-dashboard-weekly-statistics-previous-week-edits
	// * bs-statistics-dashboard-weekly-statistics-previous-week-views
	const previousWeekMsg =
		'bs-statistics-dashboard-weekly-statistics-previous-week' +
		'-' + this.widgetType;

	$widgetContent.append(
		$( '<div>' ).append(
			$( '<span>' ).text( mw.msg( lastWeekMsg ) ),
			$( '<span>' ).text( this.lastWeekAmount )
		),
		$( '<div>' ).append(
			$( '<span>' ).text( mw.msg( previousWeekMsg ) ),
			$( '<span>' ).text( this.previousWeekAmount )
		)
	);

	return $widgetContent;
};
