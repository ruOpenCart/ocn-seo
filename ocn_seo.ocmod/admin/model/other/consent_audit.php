<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

class ConsentAudit extends \Opencart\System\Engine\Model {
	public function scan(int $store, int $language): array {
		$p = DB_PREFIX;
		$keys = ['config_account_id', 'config_checkout_id', 'config_return_id', 'config_affiliate_id',
			'config_cookie_id', 'other_privacy_consent_information_id', 'other_privacy_policy_information_id'];
		$extra = ['module_quick_order_information_id','module_quick_order_status','other_privacy_status','other_privacy_consent_status','config_language_catalog'];
		$list = "'" . implode("','", array_merge($keys, $extra)) . "'";
		$settings = [];
		foreach ($this->db->query("SELECT store_id, `key`, value FROM `{$p}setting` WHERE store_id IN (0,$store)
			AND `key` IN ($list) ORDER BY store_id, setting_id")->rows as $row) {
			if (str_starts_with($row['key'], 'module_quick_order_') && (int)$row['store_id'] !== $store) continue;
			$settings[$row['key']] = $row['value'];
		}

		if (!empty($settings['module_quick_order_status'])) {
			$keys[] = 'module_quick_order_information_id';
			if (empty($settings['module_quick_order_information_id']) && !empty($settings['other_privacy_status']) && !empty($settings['other_privacy_consent_status'])) {
				$settings['module_quick_order_information_id'] = $settings['other_privacy_consent_information_id'] ?? 0;
			}
		}

		$rows = [];
		foreach ($keys as $key) {
			$id = (int)($settings[$key] ?? 0);
			$quick = $key === 'module_quick_order_information_id';
			if (!$id && !$quick) continue;
			$item = $this->db->query("SELECT i.status, s.store_id, d.title, d.description FROM `{$p}information` i
				LEFT JOIN `{$p}information_to_store` s ON s.information_id=i.information_id AND s.store_id=$store
				LEFT JOIN `{$p}information_description` d ON d.information_id=i.information_id AND d.language_id=$language
				WHERE i.information_id=$id")->row;
			$state = match (true) {
				!$item => 'missing',
				!$item['status'] || !isset($item['store_id']) => 'inactive',
				!self::hasText($item['title']) || !self::hasText($item['description']) => 'untranslated',
				default => 'available'
			};
			$rows[] = ['key'=>$key, 'id'=>$id, 'state'=>$state, 'kind'=>$quick ? 'information' : 'consent'];
		}

		return ['rows'=>$rows, 'source'=>$settings['config_language_catalog'] ?? $this->config->get('config_language_catalog')];
	}

	private static function hasText(?string $value): bool {
		$text = strip_tags(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		return (bool)preg_match('/[^\s\p{Z}\p{Cf}]/u', $text);
	}
}
