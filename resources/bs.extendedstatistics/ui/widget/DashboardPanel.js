bs.util.registerNamespace( 'bs.extendedstatistics.ui.widget' );

/**
 * Panel of the statistics dashboard, which embeds a chart of the dashboard service as iframe.
 *
 * The dashboard service is currently Grafana, so the iframe URL parameters follow
 * Grafana conventions: "var-*" set dashboard variables, "auth_token" carries the JWT.
 *
 * @class
 * @extends OO.ui.Widget
 * @param {Object} [cfg] Panel configuration, see StatisticsDashboard special page
 */
bs.extendedstatistics.ui.widget.DashboardPanel = function ( cfg ) {
	bs.extendedstatistics.ui.widget.DashboardPanel.super.call( this, {
		classes: [ 'bs-extendedstatistics-dashboard-panel' ]
	} );

	this.config = cfg || {};

	this.currentTimeRange = null;
	this.currentNamespaces = null;
	this.currentTitle = null;

	this.applyVersion = 0;

	this.timeRangeMap = {
		'24h': {
			labelMsg: 'bs-statistics-dashboard-time-period-span-day',
			urlParamVal: 1
		},
		'7d': {
			labelMsg: 'bs-statistics-dashboard-time-period-span-week',
			urlParamVal: 7
		},
		'30d': {
			labelMsg: 'bs-statistics-dashboard-time-period-span-month',
			urlParamVal: 30
		}
	};

	if ( !this.config.hasOwnProperty( 'iframeUrl' ) || !this.config.iframeUrl ) {
		return;
	}

	this.baseIframeUrl = this.config.iframeUrl;

	if ( this.config.hasOwnProperty( 'titleMessage' ) && this.config.titleMessage ) {
		this.$element.append(
			$( '<p>' ).text(
				mw.msg( this.config.titleMessage )
			)
		);
	}

	if ( this.config.hasOwnProperty( 'displayTimeRange' ) && this.config.displayTimeRange ) {
		this.$timeRange = $( '<p>' ).text(
			mw.msg( 'bs-statistics-dashboard-time-period-span-month' )
		).addClass( 'bs-extendedstatistics-dashboard-time-period-span' );

		this.$element.append( this.$timeRange );
	}

	if ( this.config.hasOwnProperty( 'supportsNamespaces' ) && this.config.supportsNamespaces ) {
		this.namespacePicker = new OOJSPlus.ui.widget.NamespaceMultiSelectWidget( {
			placeholder: mw.msg( 'bs-statistics-dashboard-namespace-placeholder' )
		} );
		this.namespacePicker.on(
			'change',
			( items ) => {
				const namespaces = items.map(
					( item ) => item.getData()
				);

				this.updateNamespaces( namespaces );
			}
		);

		this.$element.append(
			this.namespacePicker.$element
		);
	}

	this.$iframe = $( '<iframe>' )
		.attr( 'src', this.config.iframeUrl )
		.attr( 'width', '100%' )
		.attr( 'frameborder', '0' )
		.attr( 'loading', 'lazy' );

	// Screen readers announce the title to describe the content of the frame
	const iframeTitleMessage = this.config.iframeTitleMessage || this.config.titleMessage;
	if ( iframeTitleMessage ) {
		this.$iframe.attr( 'title', mw.msg( iframeTitleMessage ) );
	}

	this.$element.append( this.$iframe );
};

OO.inheritClass( bs.extendedstatistics.ui.widget.DashboardPanel, OO.ui.Widget );

bs.extendedstatistics.ui.widget.DashboardPanel.prototype.applyUrlState = function () {
	// Panel was rendered without an iframe, because there is no URL configured for it
	if ( !this.$iframe ) {
		return;
	}

	const url = new URL( this.baseIframeUrl );
	const params = url.searchParams;

	if ( this.currentTimeRange && this.config.supportsTimeRange ) {
		params.set( 'var-period_days', this.currentTimeRange );
	}

	if ( this.config.supportsNamespaces ) {
		if ( this.currentNamespaces && this.currentNamespaces.length ) {
			params.set( 'var-namespace_id', this.currentNamespaces.join( '|' ) );
		} else {
			params.delete( 'var-namespace_id' );
		}
	}

	if ( this.config.supportsTitle ) {
		if ( this.currentTitle ) {
			params.set( 'var-title_id', this.currentTitle );
		} else {
			params.delete( 'var-title_id' );
		}
	}

	// If JWT is not configured (no auth_token in original URL), apply immediately
	if ( !params.has( 'auth_token' ) ) {
		this.$iframe[ 0 ].src = url.toString();
		return;
	}

	const version = ++this.applyVersion;

	bs.extendedstatistics.ui.widget.DashboardPanel.refreshAuthToken().then( ( token ) => {
		// Discard if a newer applyUrlState() call was made while we waited
		if ( version !== this.applyVersion ) {
			return;
		}

		if ( token ) {
			params.set( 'auth_token', token );
		}

		this.$iframe[ 0 ].src = url.toString();
	} ).catch( () => {
		// On failure, apply with the existing (possibly stale) token
		if ( version !== this.applyVersion ) {
			return;
		}

		this.$iframe[ 0 ].src = url.toString();
	} );
};

bs.extendedstatistics.ui.widget.DashboardPanel.prototype.updateTimeRange = function ( range ) {
	if ( !this.config.supportsTimeRange ) {
		return;
	}

	if ( this.$timeRange ) {
		this.$timeRange.text(
			mw.msg( this.timeRangeMap[ range ].labelMsg )
		);
	}

	this.currentTimeRange = this.timeRangeMap[ range ].urlParamVal;
	this.applyUrlState();
};

bs.extendedstatistics.ui.widget.DashboardPanel.prototype.updateNamespaces = function ( namespaces ) {
	if ( !this.config.supportsNamespaces ) {
		return;
	}

	this.currentNamespaces = namespaces;
	this.applyUrlState();
};

bs.extendedstatistics.ui.widget.DashboardPanel.prototype.updateTitle = function ( title ) {
	if ( !this.config.supportsTitle ) {
		return;
	}

	this.currentTitle = title;
	this.applyUrlState();
};

/**
 * In-flight token request, shared between all panels
 *
 * @static
 * @type {jQuery.Promise|null}
 */
bs.extendedstatistics.ui.widget.DashboardPanel.pendingTokenRequest = null;

/**
 * Shared token provider. Returns a promise that resolves with a fresh JWT string.
 * Multiple panels calling this simultaneously share the same in-flight request.
 *
 * @static
 * @return {jQuery.Promise}
 */
bs.extendedstatistics.ui.widget.DashboardPanel.refreshAuthToken = function () {
	if ( bs.extendedstatistics.ui.widget.DashboardPanel.pendingTokenRequest ) {
		return bs.extendedstatistics.ui.widget.DashboardPanel.pendingTokenRequest;
	}

	const api = new mw.Rest();
	const promise = api.get( '/bs-extendedstatistics/v1/jwt' )
		.then( ( data ) => data.token || null )
		.catch( () => null )
		.always( () => {
			bs.extendedstatistics.ui.widget.DashboardPanel.pendingTokenRequest = null;
		} );

	bs.extendedstatistics.ui.widget.DashboardPanel.pendingTokenRequest = promise;

	return promise;
};
