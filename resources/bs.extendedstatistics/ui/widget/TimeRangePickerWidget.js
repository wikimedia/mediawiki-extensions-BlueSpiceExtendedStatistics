bs.util.registerNamespace( 'bs.extendedstatistics.ui.widget' );

bs.extendedstatistics.ui.widget.TimeRangePickerWidget = function () {
	bs.extendedstatistics.ui.widget.TimeRangePickerWidget.super.call( this );

	this.dropdownOptions = [
		{
			data: '24h',
			label: mw.msg( 'bs-statistics-dashboard-time-range-option-day' )
		},
		{
			data: '7d',
			label: mw.msg( 'bs-statistics-dashboard-time-range-option-week' )
		},
		{
			data: '30d',
			label: mw.msg( 'bs-statistics-dashboard-time-range-option-month' )
		}
	];

	this.addElements();

	this.$element.addClass( 'bs-extendedstatistics-time-range-picker' );
};

OO.inheritClass( bs.extendedstatistics.ui.widget.TimeRangePickerWidget, OO.ui.Widget );

bs.extendedstatistics.ui.widget.TimeRangePickerWidget.prototype.addElements = function () {
	this.dropdownInputWidget = new OO.ui.DropdownInputWidget( {
		options: this.dropdownOptions,
		value: '30d'
	} );
	this.dropdownInputWidget.on(
		'change',
		( item ) => {
			this.emit( 'timeRangeChange', item );
		}
	);

	this.$element.append(
		new OO.ui.IconWidget( {
			icon: 'clock'
		} ).$element,

		// Label is only visible to screen readers
		new OO.ui.FieldLayout( this.dropdownInputWidget, {
			label: mw.msg( 'bs-statistics-dashboard-time-range-label' ),
			invisibleLabel: true
		} ).$element,

		new OO.ui.IconWidget( {
			icon: 'zoomIn'
		} ).$element
	);
};
