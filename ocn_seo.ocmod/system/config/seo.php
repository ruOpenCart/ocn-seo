<?php
// Entities, events and default settings of the ocn_seo extension.
// Read by admin/controller/other/seo.php and by ocn/re/build.php,
// which writes the same rows into the install SQL of the Russian Edition.

// Items with an SEO URL.
// route: admin form controller, its save action gets the empty keywords filled,
// key: seo_url key (path is the category path, its keyword includes the parent keyword),
// table: main table, description: table with the name, name: name column,
// store: table of the stores the item is in.
// The form posts <code>_description[language_id][name] (manufacturer: name) and
// <code>_seo_url[store_id][language_id].
$_['ocn_seo_entities'] = [
	'product'      => [
		'route'       => 'catalog/product',
		'key'         => 'product_id',
		'table'       => 'product',
		'description' => 'product_description',
		'name'        => 'name',
		'store'       => 'product_to_store'
	],
	'category'     => [
		'route'       => 'catalog/category',
		'key'         => 'path',
		'table'       => 'category',
		'description' => 'category_description',
		'name'        => 'name',
		'store'       => 'category_to_store'
	],
	'manufacturer' => [
		'route'       => 'catalog/manufacturer',
		'key'         => 'manufacturer_id',
		'table'       => 'manufacturer',
		'description' => '',
		'name'        => 'name',
		'store'       => 'manufacturer_to_store'
	],
	'information'  => [
		'route'       => 'catalog/information',
		'key'         => 'information_id',
		'table'       => 'information',
		'description' => 'information_description',
		'name'        => 'title',
		'store'       => 'information_to_store'
	],
	'article'      => [
		'route'       => 'cms/article',
		'key'         => 'article_id',
		'table'       => 'article',
		'description' => 'article_description',
		'name'        => 'name',
		'store'       => 'article_to_store'
	],
	'topic'        => [
		'route'       => 'cms/topic',
		'key'         => 'topic_id',
		'table'       => 'topic',
		'description' => 'topic_description',
		'name'        => 'name',
		'store'       => 'topic_to_store'
	]
];

$_['ocn_seo_events'] = [];

foreach ($_['ocn_seo_entities'] as $code => $entity) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_fill_' . $code,
		'description' => 'Fills the empty SEO URL keywords of the ' . $code . ' form from the name before it is saved.',
		'trigger'     => 'admin/controller/' . $entity['route'] . '.save/before',
		'action'      => 'extension/ocn_seo/other/seo.fill',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($code, $entity);

// /sitemap.xml and /robots.txt have no file in the store root: the server passes them to index.php
// as _route_, OpenCart finds no SEO URL and opens error/not_found (common/home while SEO URLs are off).
// Before that page the event serves the sitemap or robots.txt instead.
foreach (['error/not_found' => 'not_found', 'common/home' => 'home'] as $trigger => $code) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_route_' . $code,
		'description' => 'Serves /sitemap.xml, its parts and /robots.txt, which have no file in the store root.',
		'trigger'     => 'catalog/controller/' . $trigger . '/before',
		'action'      => 'extension/ocn_seo/other/seo.route',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($trigger, $code);

$_['ocn_seo_events'][] = [
	'code'        => 'ocn_seo_meta_before',
	'description' => 'Page number in the title and description of a listing, canonical where OpenCart misses or gets it wrong, X-Robots-Tag on pages closed from indexing.',
	'trigger'     => 'catalog/view/common/header/before',
	'action'      => 'extension/ocn_seo/other/meta.before',
	'status'      => 1,
	'sort_order'  => 0
];

$_['ocn_seo_events'][] = [
	'code'        => 'ocn_seo_meta_after',
	'description' => 'Meta robots noindex, Open Graph and Twitter Card tags in the page head.',
	'trigger'     => 'catalog/view/common/header/after',
	'action'      => 'extension/ocn_seo/other/meta.after',
	'status'      => 1,
	'sort_order'  => 0
];

// Pages with schema.org JSON-LD: BreadcrumbList on all, Product on product/product,
// Organization on common/home. The markup goes before </body> of the page view.
$_['ocn_seo_jsonld_views'] = [
	'common/home',
	'product/product',
	'product/category',
	'product/manufacturer_info',
	'product/special',
	'information/information',
	'cms/blog',
	'cms/blog_info'
];

foreach ($_['ocn_seo_jsonld_views'] as $view) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_jsonld_' . str_replace('/', '_', $view),
		'description' => 'schema.org JSON-LD markup on the ' . $view . ' page.',
		'trigger'     => 'catalog/view/' . $view . '/after',
		'action'      => 'extension/ocn_seo/other/jsonld.page',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($view);

// SEO fields of the admin forms: H1, noindex, main category of a product, manufacturer description.
foreach ($_['ocn_seo_entities'] as $code => $entity) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_fields_form_' . $code,
		'description' => 'SEO fields in the ' . $code . ' form.',
		'trigger'     => 'admin/view/' . $entity['route'] . '_form/after',
		'action'      => 'extension/ocn_seo/other/fields.form',
		'status'      => 1,
		'sort_order'  => 0
	];

	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_fields_save_' . $code,
		'description' => 'Saves the SEO fields of the ' . $code . ' form.',
		'trigger'     => 'admin/controller/' . $entity['route'] . '.save/after',
		'action'      => 'extension/ocn_seo/other/fields.save',
		'status'      => 1,
		'sort_order'  => 0
	];

	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_fields_delete_' . $code,
		'description' => 'Deletes the SEO fields of deleted ' . $code . ' items.',
		'trigger'     => 'admin/controller/' . $entity['route'] . '.delete/after',
		'action'      => 'extension/ocn_seo/other/fields.delete',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($code, $entity);

$_['ocn_seo_events'][] = [
	'code'        => 'ocn_seo_fields_editor',
	'description' => 'Text editor for the manufacturer description.',
	'trigger'     => 'admin/controller/catalog/manufacturer.form/before',
	'action'      => 'extension/ocn_seo/other/fields.editor',
	'status'      => 1,
	'sort_order'  => 0
];

// Storefront pages of the items: their H1, the manufacturer description, product breadcrumbs.
$_['ocn_seo_fields_views'] = [
	'product/product'           => 'product',
	'product/category'          => 'category',
	'product/manufacturer_info' => 'manufacturer',
	'information/information'   => 'information',
	'cms/blog'                  => 'topic',
	'cms/blog_info'             => 'article'
];

foreach ($_['ocn_seo_fields_views'] as $view => $type) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_fields_' . str_replace('/', '_', $view),
		'description' => 'H1 of the ' . $type . ' page' . ($type == 'manufacturer' ? ' and the manufacturer description.' : '.'),
		'trigger'     => 'catalog/view/' . $view . '/after',
		'action'      => 'extension/ocn_seo/other/fields.page',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($view, $type);

$_['ocn_seo_events'][] = [
	'code'        => 'ocn_seo_fields_breadcrumbs',
	'description' => 'Breadcrumbs of a product opened without a category: by its main or deepest category.',
	'trigger'     => 'catalog/view/product/product/before',
	'action'      => 'extension/ocn_seo/other/fields.breadcrumbs',
	'status'      => 1,
	'sort_order'  => 0
];

$_['ocn_seo_events'][] = [
	'code'        => 'ocn_seo_redirect',
	'description' => 'Redirect table: an address that is not found leads to its new address, or goes to the 404 log. Runs after the sitemap and robots.txt, which take their addresses first.',
	'trigger'     => 'catalog/controller/error/not_found/before',
	'action'      => 'extension/ocn_seo/other/redirect',
	'status'      => 1,
	'sort_order'  => 10
];

// Lists of products (catalog/product.getProducts and others): the keywords of their links are
// read ahead in one query.
foreach (['getProducts', 'getRelated', 'getSpecials'] as $method) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_prefetch_' . strtolower(substr($method, 3)),
		'description' => 'Reads the SEO URLs of a list of products in one query for the router.',
		'trigger'     => 'catalog/model/catalog/product.' . $method . '/after',
		'action'      => 'extension/ocn_seo/startup/router.prefetch',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($method);

// SEO URL history: the keywords of an item before its form is saved and after; a changed one is
// kept for the router. The triggers match every save and delete, the action takes the items.
foreach (['before' => 'save/before', 'after' => 'save/after', 'delete' => 'delete/after'] as $code => $trigger) {
	$_['ocn_seo_events'][] = [
		'code'        => 'ocn_seo_history_' . $code,
		'description' => 'SEO URL history: keeps the keyword an item had before it was changed.',
		'trigger'     => 'admin/controller/*.' . $trigger,
		'action'      => 'extension/ocn_seo/other/history.' . $code,
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($code, $trigger);

// SEO URL router: from the startup table of OpenCart, after the core has read the address.
$_['ocn_seo_startups'] = [
	[
		'code'        => 'ocn_seo_router',
		'description' => 'SEO URL router: item addresses without service words, product address modes, 301 to the address of the page.',
		'action'      => 'catalog/extension/ocn_seo/startup/router',
		'status'      => 1,
		'sort_order'  => 0
	]
];

// Parts of the sitemap: storefront route and its parameter, sitemap-<type>-<page>.xml.
$_['ocn_seo_sitemap_types'] = [
	'home'         => ['route' => 'common/home', 'param' => ''],
	'information'  => ['route' => 'information/information', 'param' => 'information_id'],
	'category'     => ['route' => 'product/category', 'param' => 'path'],
	'product'      => ['route' => 'product/product', 'param' => 'product_id'],
	'manufacturer' => ['route' => 'product/manufacturer.info', 'param' => 'manufacturer_id'],
	'topic'        => ['route' => 'cms/blog', 'param' => 'topic_id'],
	'article'      => ['route' => 'cms/blog.info', 'param' => 'article_id']
];

// Pages robots.txt closes by their SEO URL ({service} in the template), path with $ at the end.
$_['ocn_seo_robots_routes'] = [
	'checkout/cart',
	'checkout/checkout',
	'account/login',
	'account/register',
	'account/forgotten',
	'account/account',
	'account/wishlist',
	'product/compare',
	'product/search'
];

// robots.txt while the setting is empty. {sitemap}: address of the sitemap of the store,
// {service}: the lines for the pages above, {host}: the store host.
$_['ocn_seo_robots_default'] = 'User-agent: *
Disallow: /*route=account/
Disallow: /*route=checkout/
Disallow: /*route=product/search
Disallow: /*route=product/compare
Disallow: /*route=error/
Disallow: /*?search=
Disallow: /*&search=
Disallow: /*?tag=
Disallow: /*&tag=
Disallow: /*?sort=
Disallow: /*&sort=
Disallow: /*?order=
Disallow: /*&order=
Disallow: /*?limit=
Disallow: /*&limit=
Disallow: /*?filter_
Disallow: /*&filter_
{service}
Clean-param: utm_source&utm_medium&utm_campaign&utm_content&utm_term&yclid&ysclid&gclid&fbclid&openstat&from

Sitemap: {sitemap}
';

// translit: simple (shch, kh, ts) or gost (GOST 7.79-2000 B: shh, x, cz).
// sitemap_limit: addresses in one part of the sitemap, at most 50 000; sitemap_cache: hours, 0 is no cache.
// robots: robots.txt template, empty is ocn_seo_robots_default.
// noindex_routes, noindex_params: comma separated, * at the end matches the beginning.
// fields: SEO fields in the admin forms and on the storefront; product_breadcrumbs: by the main category.
// router: the SEO URL router; url_product: short, category or manufacturer; url_language: the default
// language without a prefix; url_suffix: '' or .html; url_slash: / at the end; url_redirect: 301.
// redirect: the redirect table; not_found: the 404 log; url_history: old SEO URLs lead to the new ones.
$_['ocn_seo_settings'] = [
	'other_seo_status'         => '1',
	'other_seo_autofill'       => '1',
	'other_seo_translit'       => 'simple',
	'other_seo_sitemap_status' => '1',
	'other_seo_sitemap_image'  => '1',
	'other_seo_sitemap_limit'  => '10000',
	'other_seo_sitemap_cache'  => '24',
	'other_seo_robots_status'  => '1',
	'other_seo_robots'         => '',
	'other_seo_canonical'      => '1',
	'other_seo_pagination'     => '1',
	'other_seo_noindex'        => '1',
	'other_seo_noindex_routes' => 'product/search, product/compare, account/*, checkout/*, affiliate/*, information/gdpr*',
	'other_seo_noindex_params' => 'sort, order, limit, filter*, search, tag',
	'other_seo_og'             => '1',
	'other_seo_jsonld'         => '1',
	'other_seo_fields'         => '1',
	'other_seo_product_breadcrumbs' => '1',
	'other_seo_router'         => '1',
	'other_seo_url_product'    => 'short',
	'other_seo_url_language'   => '1',
	'other_seo_url_suffix'     => '',
	'other_seo_url_slash'      => '0',
	'other_seo_url_redirect'   => '1',
	'other_seo_redirect'       => '1',
	'other_seo_not_found'      => '1',
	'other_seo_url_history'    => '1'
];
