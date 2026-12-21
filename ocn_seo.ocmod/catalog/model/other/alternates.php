<?php
namespace Opencart\Catalog\Model\Extension\OcnSeo\Other;

class Alternates extends \Opencart\System\Engine\Model {
	/** The current page already identifies a visible item in this store. Only its translations vary. */
	public function getLanguageIds(string $type, int $id): array {
		if ($type === '' && !$id) {
			$descriptions = (array)$this->config->get('config_description');
			$translated = array_filter($descriptions, static fn($row): bool => trim((string)($row['meta_title'] ?? '')) !== '');
			return array_map('intval', array_keys($translated));
		}

		if (!$id) {
			return [];
		}
		if ($type === 'manufacturer' && $this->config->get('other_seo_fields')) {
			$sql = "SELECT language_id FROM `" . DB_PREFIX . "ocn_seo_description` WHERE type = 'manufacturer' AND item_id = " . $id .
				" AND (TRIM(meta_title) <> '' OR TRIM(meta_h1) <> '' OR TRIM(description) <> '' OR TRIM(meta_description) <> '')";
		} elseif (in_array($type, ['category', 'product', 'article', 'topic', 'information'], true)) {
			$field = $type === 'information' ? 'title' : 'name';
			$sql = "SELECT language_id FROM `" . DB_PREFIX . $type . "_description` WHERE `" . $type . "_id` = " . $id . " AND TRIM(`" . $field . "`) <> ''";
		} else {
			return [];
		}

		return array_map('intval', array_column($this->db->query($sql)->rows, 'language_id'));
	}
}
