<?php
namespace Opencart\Extension\OcnSeo\System\Library;
/**
 * Class Translit
 *
 * Makes an SEO URL keyword from a name: Cyrillic to Latin, lower case, words joined by hyphens.
 *
 * Schemes:
 * - simple: the usual spelling of Russian words in web addresses (shch, kh, ts, y);
 * - gost: GOST 7.79-2000 system B without the apostrophes (shh, x, cz/c, j).
 *
 * @package Opencart\Extension\OcnSeo\System\Library
 */
final class Translit {
	/**
	 * Letters both schemes write the same way. Ukrainian and Belarusian letters are included.
	 */
	private const COMMON = [
		'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ж' => 'zh', 'з' => 'z',
		'и' => 'i', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
		'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'ч' => 'ch', 'ш' => 'sh', 'ъ' => '', 'ы' => 'y',
		'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ё' => 'yo',
		'і' => 'i', 'ї' => 'yi', 'є' => 'ye', 'ґ' => 'g', 'ў' => 'u'
	];

	private const SIMPLE = ['й' => 'y', 'х' => 'kh', 'ц' => 'ts', 'щ' => 'shch'];

	private const GOST = ['й' => 'j', 'х' => 'x', 'ц' => 'cz', 'щ' => 'shh'];

	private const LATIN = [
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c',
		'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
		'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'œ' => 'oe',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss', 'ł' => 'l',
		'ś' => 's', 'š' => 's', 'ž' => 'z', 'ź' => 'z', 'ż' => 'z', 'č' => 'c', 'ć' => 'c', 'ř' => 'r',
		'ě' => 'e', 'ę' => 'e', 'ą' => 'a', 'ń' => 'n', 'ğ' => 'g', 'ş' => 's', 'ı' => 'i'
	];

	/**
	 * Keyword from a name.
	 *
	 * @param string $text   name, may contain HTML entities
	 * @param string $scheme simple, compact or gost
	 * @param int    $max    longest keyword, cut at a hyphen where possible
	 *
	 * @return string empty if nothing is left
	 */
	public static function slug(string $text, string $scheme = 'simple', int $max = 64): string {
		$text = mb_strtolower(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), 'UTF-8');

		$map = self::COMMON + ($scheme == 'gost' ? self::GOST : self::SIMPLE);
		if ($scheme === 'compact') {
			$map = ['ё' => 'e', 'щ' => 'sch', 'х' => 'h', 'ц' => 'c', 'й' => 'i'] + $map;
		}

		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$result = '';

		foreach ($chars as $i => $char) {
			// GOST 7.79-2000 B: ц is c before и, е, ы, й (and і, є), cz elsewhere.
			if ($char == 'ц' && $scheme == 'gost' && in_array($chars[$i + 1] ?? '', ['и', 'е', 'ы', 'й', 'і', 'є'], true)) {
				$result .= 'c';

				continue;
			}

			$result .= $map[$char] ?? $char;
		}

		// Latin letters with diacritics: é -> e. The table covers servers without the intl extension.
		$result = strtr($result, self::LATIN);

		if (class_exists('Normalizer')) {
			$result = (string)preg_replace('/\p{Mn}+/u', '', (string)\Normalizer::normalize($result, \Normalizer::FORM_D));
		}

		$result = str_replace(['&', '+'], ['-and-', '-plus-'], $result);
		$result = trim((string)preg_replace('/[^a-z0-9]+/', '-', $result), '-');

		if (strlen($result) > $max) {
			$cut = substr($result, 0, $max);
			$hyphen = strrpos($cut, '-');

			$result = rtrim($hyphen !== false && $hyphen > $max / 2 ? substr($cut, 0, $hyphen) : $cut, '-');
		}

		return $result;
	}
}
