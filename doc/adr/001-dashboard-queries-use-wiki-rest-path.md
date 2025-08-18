# Dashboard queries address the wiki by its REST path

Date: 2026-12-17

Status: Accepted

## Context

Special:StatisticsDashboard embeds panels of the dashboard service (Grafana with the Infinity datasource) in iframes.
The dashboard service gets the data from `/bs-extendedstatistics/v1/metrics` of the wiki that embeds the panel. It
sends the API key and the viewer as `dashboardUser`. The value is `<user ID>@<wiki ID>`, which is the `sub` claim of
the JWT ([StatisticsPayloadProvider.php:40][payload-sub]). The handler returns only the rows that this viewer may read
in that wiki.

In a farm, one web server serves all instances, so each request has to select an instance. There are two ways to do
that:

- **REST path**: `/<instance>/rest.php/...`. This is the URL the browser uses for that instance.
- **`sfr` query parameter**: `/w/rest.php/...?sfr=<instance>`. This is the parameter NginX passes to the farm
  dispatcher.

A request reaches an instance like this:

1. NginX rewrites `/<instance>/<script>.php/<path>` to `/w/<script>.php/<path>?sfr=<instance>`
   ([nginx_bluespice:79][nginx-instance]), and every other `/w/...` URI to `/w/...?sfr=w`
   ([nginx_bluespice:77][nginx-root]). PHP gets the URI the client sent as `REQUEST_URI`, not the rewritten one
   ([nginx_bluespice:18-21][nginx-wellknown]).
2. The farm dispatcher selects the instance from `sfr` and then removes `sfr` from the request
   ([Dispatcher.php:191-197][dispatcher-sfr]). The instance gets `$wgScriptPath = <WIKI_BASE_PATH><instance>`
   ([Farm.Base.post.php:5][farm-scriptpath]), so its `$wgRestPath` is `<WIKI_BASE_PATH><instance>/rest.php`
   ([MainConfigSchema.php:418-430][core-restpath]).
3. The REST router serves a request only if `REQUEST_URI` starts with `$wgRestPath` or `$wgScriptPath/rest.php`
   ([Router.php:150-163][core-router-prefix]). Otherwise it responds `404 rest-prefix-mismatch`
   ([Router.php:171-177][core-router-404]).

The dashboard service builds a request like this:

4. The request URL is the datasource URL followed by the query URL ([request.go:61-64][inf-url]). The URL must
   have the origin of the datasource URL ([request.go:70-80][inf-origin]); this check was added in Infinity 4.1.8
   ([changelog][inf-changelog]). The URL must also start with an `allowedHosts` entry and have that entry's host name
   ([client.go:253-281][inf-allowed]).
5. Infinity sets secure query fields such as `dashboardUser` on the server, replacing any query parameter with the
   same name ([request.go:87-94][inf-secure]).
6. Viewers control dashboard variables, including `var-api_path` in the panel URL. Grafana OSS has no data source
   permissions, so a viewer can send any query to the datasource ([Grafana docs][grafana-ds-permissions]).
   The path of a request is therefore controlled by the viewer.

Verified on a farm with the instance `en`:

| Request to `wiki-web` | Response |
|---|---|
| `/en/rest.php/bs-extendedstatistics/v1/metrics` with the API key and `dashboardUser=<ID>@<wiki ID of en>` | `200` |
| The same, with `dashboardUser=<ID>@<wiki ID of the root wiki>` | `403 dashboardUser belongs to a different wiki` |
| `/w/rest.php/bs-extendedstatistics/v1/metrics?sfr=en&...` | `404 rest-prefix-mismatch`, because `/w/rest.php/...` is not inside the REST API base path `/en/rest.php` |
| Go `net/http` client with Infinity's checks, datasource URL `http://wiki-web:9090/w/rest.php`, query URL `/bs-extendedstatistics/../../api.php` | Passes the origin and `allowedHosts` checks, the path is sent unchanged, NginX resolves `..` and `api.php` responds |

## Decision

The dashboard service addresses the wiki that embeds a panel by that wiki's REST path:

- Special:StatisticsDashboard adds `$wgRestPath` of the current wiki to every panel URL as `var-api_path`
  ([StatisticsDashboard.php:327-337][special-api-path]).
- Every query of the provisioned dashboards requests `${api_path}/bs-extendedstatistics/v1/metrics`, and `api_path`
  is a hidden textbox variable (`docker-bluespice-statisticsdashboard`,
  `root-fs/etc/grafana/provisioning/dashboards/bluespice/BlueSpice.json`).
- The datasource URL is the origin of the wiki web server without a path, e.g. `WIKI_API_URL=http://wiki-web:9090`.
  It is also the only `allowedHosts` entry.
- Requests from the dashboard service do not use `sfr`.
- Instances are kept apart by `MetricsHandler`, not by the URL. It checks:
  - the API key ([MetricsHandler.php:73-84][mh-api-key]);
  - that there is exactly one `dashboardUser` parameter ([MetricsHandler.php:96-109][mh-unambiguous]);
  - that the wiki ID in `dashboardUser` is the current wiki ([MetricsHandler.php:125-128][mh-wiki]).

## Consequences

- No NginX change is needed: requests use the existing farm rules.
- `$wgRestPath` already contains `WIKI_BASE_PATH`, the instance and any custom REST path. It is also correct for the
  root wiki and for editions without a farm. The extension does not depend on BlueSpiceWikiFarm or on instance names.
- Other server-to-server requests to instances also use the instance's script path:
  [ForeignRequestExecution.php:29][farm-foreign], [ConfigureContentTransfer.php:88][farm-content-transfer],
  [PopulateWikiMap.php:28][farm-wikimap].
- A path in the datasource URL breaks every query, because Infinity appends `api_path` to it (e.g.
  `/w/rest.php/en/rest.php/...` responds `404`). The same applies to `WIKI_BASE_PATH`, which `$wgRestPath` already
  contains.
- The dashboard service can send the API key to any path on the wiki web server. A path in the datasource URL would
  not prevent this (last row of the table). The API key must therefore grant nothing outside `MetricsHandler`, and any
  change to `MetricsHandler` must keep the three checks listed in the Decision.
- A missing or changed `api_path` cannot expose another wiki's data. It selects another wiki on the same web server,
  and that wiki's handler rejects the viewer with `403`.
- The image installs the latest Infinity version (`Dockerfile`). Before 4.1.8, Infinity does not check the origin.
  `allowedHosts` still keeps requests on the wiki web server's host name.
- The root wiki and all instances publish the same JWKS, so the dashboard service needs only one
  `GF_AUTH_JWT_JWK_SET_URL`.

## Alternatives considered

### `sfr` query parameter

In this design the datasource URL is `<origin><WIKI_BASE_PATH>w/rest.php`, and the special page passes the instance
as `sfr`. It was rejected for these reasons:

- It does not work. The request URI is `/w/rest.php/...`, but the selected instance's `$wgRestPath` is
  `/<instance>/rest.php`, so the REST router responds `404 rest-prefix-mismatch` (step 3 and the table).
- Making it work would need either a change in MediaWiki core, or NginX setting `REQUEST_URI` from a query
  parameter. NginX already does the latter for `/.well-known/` ([nginx_bluespice:14-35][nginx-wellknown]), and each
  such rule needs `WIKI_BASE_PATH` placeholders.
- The parameter order selects the instance. NginX prepends `sfr=w` ([nginx_bluespice:77][nginx-root]), so the query
  becomes `sfr=w&sfr=<instance>`, and PHP uses the last value.
- The special page would need the instance name (`FARMER_CALLED_INSTANCE`,
  [Dispatcher.php:219][dispatcher-instance]), which exists only in a farm.
- `sfr` is internal between NginX and PHP. The dispatcher and
  [HandleSharedResources.php:445][farm-shared-resources] remove it, and no other service request uses it.
- The path in the datasource URL would not restrict the dashboard service (see Consequences).

[payload-sub]: ../../src/Payload/StatisticsPayloadProvider.php#L40
[special-api-path]: ../../src/Special/StatisticsDashboard.php#L327-L337
[mh-api-key]: ../../src/Rest/MetricsHandler.php#L73-L84
[mh-unambiguous]: ../../src/Rest/MetricsHandler.php#L96-L109
[mh-wiki]: ../../src/Rest/MetricsHandler.php#L125-L128
[nginx-wellknown]: https://github.com/hallowelt/docker-bluespice-wiki/blob/75b385547154a69f3526dda65bf7599f6664fcc7/root-fs/app/conf/nginx_bluespice#L14-L35
[nginx-root]: https://github.com/hallowelt/docker-bluespice-wiki/blob/75b385547154a69f3526dda65bf7599f6664fcc7/root-fs/app/conf/nginx_bluespice#L77
[nginx-instance]: https://github.com/hallowelt/docker-bluespice-wiki/blob/75b385547154a69f3526dda65bf7599f6664fcc7/root-fs/app/conf/nginx_bluespice#L79
[farm-scriptpath]: https://github.com/hallowelt/docker-bluespice-wiki/blob/75b385547154a69f3526dda65bf7599f6664fcc7/root-fs/app/conf/LocalSettings.d/Farm.Base.post.php#L5
[dispatcher-sfr]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/Dispatcher.php#L191-L197
[dispatcher-instance]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/Dispatcher.php#L219
[farm-foreign]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/ForeignRequestExecution.php#L29
[farm-content-transfer]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/Hook/Integration/ConfigureContentTransfer.php#L88
[farm-wikimap]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/Hook/PopulateWikiMap.php#L28
[farm-shared-resources]: https://github.com/wikimedia/mediawiki-extensions-BlueSpiceWikiFarm/blob/654d2c820215d9453c9f833e85d341ad2df21ba7/src/Hook/HandleSharedResources.php#L445
[core-restpath]: https://github.com/wikimedia/mediawiki/blob/1.47.0/includes/MainConfigSchema.php#L418-L430
[core-router-prefix]: https://github.com/wikimedia/mediawiki/blob/1.47.0/includes/Rest/Router.php#L150-L163
[core-router-404]: https://github.com/wikimedia/mediawiki/blob/1.47.0/includes/Rest/Router.php#L171-L177
[inf-url]: https://github.com/grafana/grafana-infinity-datasource/blob/v4.1.8/pkg/infinity/request.go#L61-L64
[inf-origin]: https://github.com/grafana/grafana-infinity-datasource/blob/v4.1.8/pkg/infinity/request.go#L70-L80
[inf-secure]: https://github.com/grafana/grafana-infinity-datasource/blob/v4.1.8/pkg/infinity/request.go#L87-L94
[inf-allowed]: https://github.com/grafana/grafana-infinity-datasource/blob/v4.1.8/pkg/infinity/client.go#L253-L281
[inf-changelog]: https://github.com/grafana/grafana-infinity-datasource/blob/v4.1.8/CHANGELOG.md#418
[grafana-ds-permissions]: https://grafana.com/docs/grafana/latest/administration/data-source-management/#data-source-permissions
