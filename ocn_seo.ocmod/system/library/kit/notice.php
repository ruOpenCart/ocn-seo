<?php
use Opencart\System\Library\Extension\OcnSeo\Kit\NoticePreference;

require_once __DIR__ . '/notice_preference.php';

// Keep translations local and support the original single-argument call.
return static function (string $language, ?object $registry = null, string $route = '', bool $version = false): string {
	$language = str_starts_with(strtolower($language), 'ru') ? 'ru-ru' : 'en-gb';
	$root = dirname(__DIR__, 3);
	$_ = [];
	require $root . '/admin/language/' . $language . '/kit/risk.php';
	$meta = json_decode(file_get_contents($root . '/install.json'), true, 512, JSON_THROW_ON_ERROR);
	$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$ack = $_['text_risk_ack'];
	[$warning, $test] = explode("\n\n", $ack, 3);
	$risk = $meta['ocn']['notice'][$language] ?? '';
	$text = '<strong>' . $escape($warning) . '</strong><br>' . $escape(trim($risk . ' ' . $test));
	$error = '<div role="alert" data-notice-error hidden>' . $escape($_['notice_error']) . '</div>';
	if ($version) {
		return '<aside class="alert alert-warning mt-3" role="note" data-ocn-notice-version="ocn_seo">'
			. $text . '<div><button type="button" class="btn btn-light mt-2" data-notice-restore hidden>'
			. $escape($_['notice_restore']) . '</button></div>' . $error . '</aside>';
	}

	$url = '';
	$revision = NoticePreference::revision($meta);
	$hidden = false;
	if ($registry && $route !== '') {
		$token = $registry->get('session')->data['user_token'] ?? '';
		if ($token && $registry->get('user')->hasPermission('access', $route)) {
			$url = html_entity_decode($registry->get('url')->link($route . '.noticePreference', 'user_token=' . $token), ENT_QUOTES, 'UTF-8');
			$hidden = NoticePreference::hidden($registry, $route, $revision);
		}
	}
	return '<link rel="stylesheet" href="../extension/ocn_seo/admin/view/stylesheet/kit/notice.css?v=0.5.0">'
		. '<aside class="alert alert-warning mx-3 my-2 small" role="note" data-ocn-notice="ocn_seo" data-url="' . $escape($url)
		. '" data-revision="' . $revision . '" data-muted="' . (int)$hidden . '">'
		. '<button type="button" class="btn btn-light float-end ms-2" data-notice-close hidden aria-label="' . $escape($_['notice_close']) . '"><span aria-hidden="true">×</span></button>'
		. $text . ($url ? '<label data-notice-choice hidden><input type="checkbox" class="form-check-input"> <span>'
		. $escape($_['notice_hide']) . '<small class="d-block">' . $escape($_['notice_hint']) . '</small></span></label>' : '')
		. $error . '</aside>'
		. '<script src="../extension/ocn_seo/admin/view/javascript/kit/notice.js?v=0.5.0" data-confirm="' . $escape($ack) . '"></script>';
};
