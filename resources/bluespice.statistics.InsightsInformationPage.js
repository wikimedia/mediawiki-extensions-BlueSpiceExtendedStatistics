( function ( $, bs ) {
	bs.util.registerNamespace( 'bs.extendedstatistics.info' );

	bs.extendedstatistics.info.InsightsInformationPage = function InsightsInformationPage( name, config ) {
		bs.extendedstatistics.info.InsightsInformationPage.super.call( this, name, config );
	};

	OO.inheritClass( bs.extendedstatistics.info.InsightsInformationPage, StandardDialogs.ui.BasePage ); // eslint-disable-line no-undef

	bs.extendedstatistics.info.InsightsInformationPage.prototype.setupOutlineItem = function () {
		bs.extendedstatistics.info.InsightsInformationPage.super.prototype.setupOutlineItem.apply( this, arguments );

		if ( this.outlineItem ) {
			this.outlineItem.setLabel( mw.message( 'bs-statistics-info-dialog-outline' ).plain() );
		}
	};

	bs.extendedstatistics.info.InsightsInformationPage.prototype.setup = function () {
		this.insightsLayout = null;
	};

	bs.extendedstatistics.info.InsightsInformationPage.prototype.onInfoPanelSelect = async function () {
		if ( !this.insightsLayout ) {
			this.insightsLayout = new OO.ui.IndexLayout( {
				expanded: false,
				framed: false
			} );

			const pluginModules = require( './pluginModules.json' );

			await mw.loader.using( pluginModules );

			const tabs = [];

			// Add integrations from other extensions
			mw.hook( 'bs.extendedstatistics.info.tabs' ).fire( tabs, this.pageName );

			const statisticsTab = new OO.ui.TabPanelLayout( 'statistics', {
				label: mw.message( 'bs-statistics-info-dialog-tab-header' ).plain(),
				expanded: false
			} );

			const $container = $( '<div>' );

			const $description = $( '<p>' ).text(
				mw.message( 'bs-statistics-info-dialog-tab-desc' ).plain()
			);

			const pageDashboardHref =
				new mw.Title( 'StatisticsDashboard', -1 ).getUrl() + '/' + mw.config.get( 'wgPageName' );

			const $linkList = $( '<ul>' );

			const $linkItem = $( '<li>' );
			$linkItem.append(
				$( '<a>' ).text(
					mw.message( 'bs-statistics-info-dialog-page-dashboard-label' ).plain()
				).attr( 'href', pageDashboardHref )
			);

			$linkList.append( $linkItem );

			$container.append( $description );
			$container.append( $linkList );

			statisticsTab.$element.append( $container );

			// Add filled "Statistics" tab
			tabs.push( statisticsTab );

			// Sort tabs by alphabet, using "name" property
			tabs.sort( ( a, b ) => a.name.localeCompare( b.name ) );

			// Add all tabs to layout
			this.insightsLayout.addTabPanels( tabs );

			this.$element.append( this.insightsLayout.$element );
		}
	};

	registryPageInformation.register( 'insights_infos', bs.extendedstatistics.info.InsightsInformationPage ); // eslint-disable-line no-undef
}( jQuery, blueSpice ) );
