<?php
// Heading
$_['heading_title']        = 'SEO';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: SEO settings saved.';
$_['text_edit']            = 'Edit SEO';
$_['text_general']         = 'General';
$_['text_generate']        = 'Fill SEO URLs';
$_['text_seo_url_off']     = 'SEO URLs are off: the storefront shows index.php?route=… addresses. Turn them on in <a href="%s">Settings → Server → Use SEO URLs</a>.';
$_['text_example_name']    = 'Щётка «Хвойная» для чистки';
$_['text_translit_simple'] = 'Common (щ — shch, х — kh, ц — ts, й — y): %s';
$_['text_translit_gost']   = 'GOST 7.79-2000, system B (щ — shh, х — x, ц — cz, й — j): %s';
$_['text_generate_info']   = 'Only empty SEO URLs are filled: for every store the item is in and for every language. Existing addresses stay. The address is made from the name in that language, or from the name in the admin language. A taken address gets -2, -3 and so on. Categories are filled from the top level down, a subcategory address starts with the address of its parent.';
$_['text_generate_start']  = 'Filling empty SEO URLs…';
$_['text_progress']        = '%s: %s processed, %s addresses added…';
$_['text_generated']       = '%s: %s addresses added.';
$_['text_entity_product']      = 'Products';
$_['text_entity_category']     = 'Categories';
$_['text_entity_manufacturer'] = 'Manufacturers';
$_['text_entity_information']  = 'Information pages';
$_['text_entity_article']      = 'Blog articles';
$_['text_entity_topic']        = 'Blog topics';
$_['text_sitemap']         = 'Sitemap';
$_['text_meta']            = 'Meta tags';
$_['text_robots']          = 'robots.txt';
$_['text_sitemap_info']    = 'XML sitemap for search engines: the home page, information pages, categories, products, manufacturers, blog topics and articles — enabled ones of the store the sitemap is asked for. /sitemap.xml lists the parts, the parts are /sitemap-product-1.xml and so on. Addresses are the same as the storefront links, in every enabled language. Ready parts are cached until they expire or the button is pressed.';
$_['text_cleared']         = 'Sitemap cache cleared, it is made anew on the next request.';
$_['text_robots_file']     = 'There is a robots.txt file in the store root. The server gives it by itself and the template below is not used. Delete or rename the file to use the template.';
$_['text_robots_seo_off']  = 'SEO URLs are off. /robots.txt comes from the template only if the server passes this address to index.php: the .htaccess rules on Apache, try_files on nginx. Otherwise the address does not open.';
$_['text_main_category_auto'] = '— the deepest of the chosen —';
$_['text_manufacturer_description'] = 'Manufacturer description';
$_['text_url']             = 'SEO URLs';
$_['text_url_info']        = 'Storefront addresses without service words: a category is /desktops/mac, a product /iphone, an information page /about-us, a brand /apple. Service pages (cart, login, search) go by their SEO URLs, as in OpenCart. Old addresses like /en-gb/product/iphone and index.php?route=… still open and are redirected to the new ones. Works while SEO URLs are on in the store settings.';
$_['text_url_product_short'] = 'Short: /iphone';
$_['text_url_product_category'] = 'With the main category: /smartphone/iphone';
$_['text_url_product_manufacturer'] = 'With the manufacturer: /apple/iphone';
$_['text_url_suffix_none'] = 'No ending';
$_['text_redirect']        = 'Redirects';
$_['text_redirect_info']   = 'Old address → new one: for moving from another CMS or after addresses change. A redirect works only if there is no page at the old address (404): it does not cover existing pages. The old address is a path from the store root or a full URL, the domain does not matter. Parameters (?id=5) count if given, their order does not. * at the end matches every address that starts so: /catalog/* → /*, the rest takes the place of * in the new address. Query parameters (utm and others) go on to the new address if the old one has none. The new address is a path of the store (/iphone) or a full URL.';
$_['text_redirect_add']    = 'Add redirect';
$_['text_redirect_edit']   = 'Edit redirect';
$_['text_redirect_list']   = 'Table';
$_['text_redirect_import'] = 'Import and export';
$_['text_redirect_saved']  = 'Redirect saved.';
$_['text_redirect_deleted'] = 'Redirects deleted.';
$_['text_imported']        = 'Added: %s, updated: %s.';
$_['text_import_skipped']  = 'Lines without an old or a new address skipped: %s.';

// Column
$_['column_entity']        = 'Items';
$_['column_missing']       = 'Empty SEO URLs';
$_['column_from']          = 'Old address';
$_['column_to']            = 'New address';
$_['column_code']          = 'Code';
$_['column_hits']          = 'Hits';
$_['column_date_used']     = 'Last hit';

// Entry
$_['entry_status']         = 'Status';
$_['entry_autofill']       = 'Fill on save';
$_['entry_translit']       = 'Transliteration';
$_['entry_canonical']      = 'Canonical';
$_['entry_pagination']     = 'Page number';
$_['entry_noindex']        = 'Close from indexing';
$_['entry_noindex_routes'] = 'Pages';
$_['entry_noindex_params'] = 'Address parameters';
$_['entry_og']             = 'Open Graph and Twitter Card';
$_['entry_jsonld']         = 'schema.org markup';
$_['entry_sitemap_url']    = 'Sitemap address';
$_['entry_sitemap_image']  = 'Product images';
$_['entry_sitemap_limit']  = 'Addresses per part';
$_['entry_sitemap_cache']  = 'Cache, hours';
$_['entry_robots']         = 'Template';
$_['entry_fields']         = 'SEO fields';
$_['entry_product_breadcrumbs'] = 'Product breadcrumbs';
$_['entry_h1']             = 'HTML Tag H1';
$_['entry_noindex_item']   = 'Close from indexing';
$_['entry_main_category']  = 'Main category';
$_['entry_description']    = 'Description';
$_['entry_meta_title']     = 'Meta Tag Title';
$_['entry_meta_description'] = 'Meta Tag Description';
$_['entry_meta_keyword']   = 'Meta Tag Keywords';
$_['entry_router']         = 'SEO URL router';
$_['entry_url_product']    = 'Product address';
$_['entry_url_language']   = 'Default language without a prefix';
$_['entry_url_suffix']     = 'Address ending';
$_['entry_url_slash']      = 'Slash at the end';
$_['entry_url_redirect']   = '301 to the main address';
$_['entry_redirect_from']  = 'Old address';
$_['entry_redirect_to']    = 'New address';
$_['entry_redirect_code']  = 'Response code';
$_['entry_redirect_status'] = 'Enabled';
$_['entry_redirect_filter'] = 'Part of the old or the new address';

// Help
$_['help_autofill']        = 'An empty SEO URL field in the form of a product, category, manufacturer, information page, article or blog topic is filled from the name when the form is saved. A filled field stays as it is.';
$_['help_translit']        = 'How Cyrillic letters become Latin. Saved addresses stay as they are.';
$_['help_canonical']       = 'OpenCart sets canonical on products, categories, manufacturers, specials and the blog. The extension adds it to the home page (the store root), information pages and articles, gives a category its full path and a blog topic the topic itself (OpenCart loses it in canonical, prev and next).';
$_['help_pagination']      = 'The second and further pages of a listing get «— page N» in the title and description, so they do not repeat the first one.';
$_['help_noindex']         = 'Meta robots «noindex, follow» and the X-Robots-Tag header: the page stays out of search, its links still count.';
$_['help_noindex_routes']  = 'Routes, comma separated, * at the end matches all that start so. By default search, compare, account, checkout, affiliate and GDPR requests.';
$_['help_noindex_params']  = 'A page with such a parameter in the address is closed: sort, products per page, filters, search, tags. * at the end matches all that start so.';
$_['help_og']              = 'Title, description, image and address of the page for links in messengers and social networks: og:type, og:title, og:description, og:url, og:image, og:locale, twitter:card. The image is of the product, category, manufacturer or article, otherwise the store logo.';
$_['help_jsonld']          = 'JSON-LD markup for search engines: Product on the product page with the price (with the special and tax, as on the page, in the visitor currency), availability, brand, images and the review rating; BreadcrumbList on every page with breadcrumbs, from them; Organization on the home page with the name, address, telephone, e-mail and logo from the store settings. No price while prices are hidden from guests. Turn it off if the theme already prints such markup.';
$_['help_sitemap_url']     = 'Add it in the webmaster tools of the search engines. It is also in the Sitemap line of robots.txt. While SEO URLs are off the address goes through index.php: the server may not pass /sitemap.xml to OpenCart.';
$_['help_sitemap_image']   = 'Main and additional product images in the sitemap (image:image).';
$_['help_sitemap_limit']   = 'From 100 to 50 000. Each product gives an address in each enabled language. Smaller parts are made faster on a slow hosting.';
$_['help_sitemap_cache']   = 'Hours a ready part is given from the cache. 0 makes it on every request. Saving the settings clears the cache too.';
$_['help_robots']          = 'Given at /robots.txt. {sitemap} is the sitemap address of the store, {host} its domain, {service} the Disallow lines for the SEO URLs of the cart, checkout, login, register, account, wishlist, compare and search in each language. Clean-param is for Yandex: addresses with utm, yclid and other tags count as one page.';
$_['help_fields']          = 'In the forms of a product, category, manufacturer, information page, blog article and topic: H1 next to the meta title, «Close from indexing» on the SEO tab, the main category of a product on the Links tab, the description and meta tags of a manufacturer. On the storefront H1 replaces the name in the page heading, a closed page gets noindex and is left out of the sitemap. The fields are kept in tables of the extension and stay when it is uninstalled.';
$_['help_product_breadcrumbs'] = 'A product opened not from a category (from the home page, search, a direct link) gets breadcrumbs by its main category or, if none is chosen, by the deepest of its categories.';
$_['help_h1']              = 'Heading on the page. Empty is the name.';
$_['help_noindex_item']    = 'Meta robots «noindex, follow» and the X-Robots-Tag header on the page, the address is left out of the sitemap.';
$_['help_main_category']   = 'Breadcrumbs of the product opened not from a category follow it. The list is the categories of the product above.';
$_['help_manufacturer_meta'] = 'Title and description of the manufacturer page. Empty is the manufacturer name.';
$_['help_router']          = 'Turn it off to get the OpenCart addresses back: /en-gb/product/iphone, /en-gb/catalog/smartphone.';
$_['help_url_product']     = 'The main category is chosen in the product form on the Links tab, without it the deepest of the product categories is taken. A product has one address: links from different categories lead to it.';
$_['help_url_language']    = 'The default language of the store opens without /en-gb at the beginning of the address, the other languages with their prefix: /ru-ru/desktops.';
$_['help_url_suffix']      = 'Added to the addresses of products, information pages and blog articles.';
$_['help_url_slash']       = '/ at the end of the other addresses: categories, manufacturers, blog topics, service pages.';
$_['help_url_redirect']    = 'A page opened by another address (index.php?route=…, an old address, other letter case, a path of another category, page=1) is redirected to its own address with 301. Only GET requests that are not AJAX; the address parameters (utm, yclid and others) stay.';
$_['help_redirect']        = 'Turn it off to stop the table without deleting it.';
$_['help_redirect_code']   = '301: the address changed for good, search engines move the page weight to the new one. 302: for a while.';
$_['help_redirect_import'] = 'Lines «old address;new address;code», a CSV of Excel or LibreOffice; the separator is ; , a tab or a comma. The code is 301 or 302, 301 by default. An old address already in the table gets the new one. The export file can be opened in a spreadsheet, edited and pasted here.';

// Button
$_['button_generate']      = 'Fill empty';
$_['button_clear']         = 'Refresh now';
$_['button_robots_default'] = 'Restore the default template';
$_['button_redirect_save'] = 'Save redirect';
$_['button_redirect_delete'] = 'Delete selected';
$_['button_redirect_import'] = 'Import';
$_['button_redirect_export'] = 'Download CSV';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify the SEO settings!';
$_['error_entity']         = 'Unknown item type.';
$_['error_redirect_from']  = 'Enter the old address: a page path or URL, not the store root.';
$_['error_redirect_to']    = 'Enter the new address: a store path or URL, without spaces.';
$_['error_redirect_loop']  = 'The new address is the old one.';
$_['error_redirect_exists'] = 'This old address already has a redirect.';
$_['error_import_empty']   = 'Paste the lines to import.';
