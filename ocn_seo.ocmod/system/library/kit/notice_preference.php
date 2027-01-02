<?php
namespace Opencart\System\Library\Extension\OcnSeo\Kit;

/** A personal display preference. Never use it as authorization or consent. */
final class NoticePreference {
	public static function revision(array $meta): string {
		return hash('sha256', json_encode(['1', $meta['ocn']['notice'] ?? [], $meta['ocn']['notice_revision'] ?? ''], JSON_THROW_ON_ERROR));
	}

	private static function path(object $registry, string $route): string {
		$user = $registry->get('user');
		$id = (int)$user->getId();
		if ($id < 1 || !$user->isLogged() || !str_starts_with($route, 'extension/ocn_seo/') || !$user->hasPermission('access', $route)) {
			return '';
		}
		return rtrim(DIR_STORAGE, '/\\') . '/ocn-notices/ocn_seo-' . $id . '.txt';
	}

	public static function hidden(object $registry, string $route, string $revision): bool {
		$file = self::path($registry, $route);
		return $file !== '' && @file_get_contents($file, false, null, 0, 65) === $revision;
	}

	public static function respond(object $registry, string $route): void {
		$request = $registry->get('request');
		$response = $registry->get('response');
		$session = $registry->get('session');
		$token = $session->data['user_token'] ?? '';
		$given = $request->get['user_token'] ?? null;
		$response->addHeader('Content-Type: application/json; charset=utf-8');
		$response->addHeader('Cache-Control: no-store');
		$status = '403 Forbidden';
		if (($request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$status = '405 Method Not Allowed';
			$response->addHeader('Allow: POST');
		} elseif (is_string($token) && $token !== '' && is_string($given) && hash_equals($token, $given)
			&& ($file = self::path($registry, $route)) !== '') {
			$meta = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/install.json'), true, 512, JSON_THROW_ON_ERROR);
			$revision = self::revision($meta);
			$value = $request->post['hidden'] ?? null;
			if (!in_array($value, ['0', '1'], true) || ($request->post['revision'] ?? null) !== $revision) {
				$status = '400 Bad Request';
			} else {
				$dir = dirname($file);
				$bytes = $value === '1' ? $revision : '-';
				$ok = (is_dir($dir) || @mkdir($dir, 0700) || is_dir($dir))
					&& @file_put_contents($file, $bytes, LOCK_EX) === strlen($bytes);
				$status = $ok ? '' : '503 Service Unavailable';
			}
		}
		if ($status !== '') {
			$response->addHeader('HTTP/1.1 ' . $status);
		}
		$response->setOutput(json_encode(['ok' => $status === '']));
	}
}
