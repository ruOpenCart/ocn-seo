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

// Column
$_['column_entity']        = 'Items';
$_['column_missing']       = 'Empty SEO URLs';

// Entry
$_['entry_status']         = 'Status';
$_['entry_autofill']       = 'Fill on save';
$_['entry_translit']       = 'Transliteration';

// Help
$_['help_autofill']        = 'An empty SEO URL field in the form of a product, category, manufacturer, information page, article or blog topic is filled from the name when the form is saved. A filled field stays as it is.';
$_['help_translit']        = 'How Cyrillic letters become Latin. Saved addresses stay as they are.';

// Button
$_['button_generate']      = 'Fill empty';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify the SEO settings!';
$_['error_entity']         = 'Unknown item type.';
