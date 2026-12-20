# OCN: SEO для OpenCart 4.1

Расширение «SEO» (Расширения → Расширения, тип «Другие») для OpenCart 4.1.0.4. SEO URL из названий (пустое поле заполняется транслитом при сохранении, пустые адреса готового каталога — одной кнопкой), XML-карта сайта, `robots.txt` по шаблону и мета-теги: canonical, номер страницы, noindex, Open Graph; микроразметка schema.org JSON-LD; SEO-поля: H1, «Закрыть от индексации», главная категория товара, описание производителя; маршрутизатор ЧПУ: адреса без служебных слов, адрес товара с главной категорией или производителем, 301 на адрес страницы; таблица редиректов для переезда. Всё работает на событиях, ядро и шаблоны не меняются.

## Требования

- OpenCart 4.1.0.4 и новее в ветке 4.1, PHP 8.1 и новее. Проверено на OpenCart 4.1.0.4.
- Проверено на PHP 8.1.34, 8.2.37, 8.3.38, 8.4.29, 8.5.14 и 8.6.1 (с MySQL 8.4.13) и на базах MySQL 8.4.13 и 9.7.4, MariaDB 11.8.10 и 12.3.4 (с PHP 8.6.1): установка и основные страницы без ошибок.
- Установка через «Расширения → Установщик» на оригинальном OpenCart. Работает со штатной темой и с AI Simple.

Расширение подменяет маршрут в событии `…/before`: `/robots.txt` и `/sitemap.xml` отдаёт расширение через событие страницы «не найдено» и главной. Так оно работает с 4.1.0.4. В 4.1.0.3 загрузчик (`system/engine/loader.php`) вызывает такое событие после того, как контроллер уже выбран, и подмена маршрута не действует.

## Установка в Russian Edition

На шаге 3 установки Russian Edition по умолчанию отмечено «Установить». Расширение включено. Если откажетесь от его установки, проверьте, как магазин отдаёт `robots.txt`. В архиве RE нет статического файла.

Если оставить только «Скопировать», установите расширение позже в разделе «Расширения → Расширения».

Если снять обе галочки, архив останется в разделе «Расширения → Установщик».

## Транслитерация

`system/library/translit.php`, класс `Opencart\Extension\OcnSeo\System\Library\Translit`, метод `slug($text, $scheme, $max = 64)`: нижний регистр, буквы в латиницу, всё остальное — дефисы, `&` — `and`, `+` — `plus`. Длинный адрес обрезается по дефису.

| Схема | й | х | ц | щ | Пример |
|---|---|---|---|---|---|
| `simple`, привычная (по умолчанию) | y | kh | ts | shch | «Щётка «Хвойная»» — `shchyotka-khvoynaya` |
| `gost`, ГОСТ 7.79-2000, система Б без апострофов | j | x | cz, перед и, е, ы, й — c | shh | `shhyotka-xvojnaya`, «Цирк» — `cirk` |

Остальные буквы одинаковы: ж — zh, ч — ch, ш — sh, ы — y, э — e, ю — yu, я — ya, ё — yo, ъ и ь пропускаются. Украинские і, ї, є, ґ и белорусская ў тоже переводятся, латиница с диакритикой (é, ü, ß, ł…) упрощается и без расширения intl.

## Автозаполнение

На каждую форму событие `ocn_seo_fill_<тип>`: `admin/controller/<маршрут>.save/before` → `extension/ocn_seo/other/seo.fill`.

| Тип | Форма | Ключ `seo_url` | Название |
|---|---|---|---|
| `product` | `catalog/product` | `product_id` | `product_description[язык][name]` |
| `category` | `catalog/category` | `path` | `category_description[язык][name]` |
| `manufacturer` | `catalog/manufacturer` | `manufacturer_id` | `name` |
| `information` | `catalog/information` | `information_id` | `information_description[язык][title]` |
| `article` | `cms/article` | `article_id` | `article_description[язык][name]` |
| `topic` | `cms/topic` | `topic_id` | `topic_description[язык][name]` |

Перед сохранением пустые поля `<тип>_seo_url[магазин][язык]` заполняются из названия на этом языке, а если его нет — на языке админки. Адрес должен быть свободен в магазине: его нет ни у другой записи, ни последней частью пути категории (так ядро ищет запись по адресу). Занятый получает -2, -3 и так далее. Сама запись свой адрес не занимает, поэтому при пересохранении он не меняется. У категории заполняется только своя часть, путь родителя добавляет модель категорий ядра. Если название пустое или из других букв, поле остаётся пустым и форма, как и без расширения, просит адрес.

## Массовое заполнение

Вкладка «Заполнение SEO URL» в настройках: сколько пустых адресов у каждого типа (для магазинов, в которых есть запись, и для всех языков) и кнопка «Заполнить пустые». Запросы `seo.generate&entity=<тип>&start=N` обрабатывают по 100 записей. Готовые адреса не меняются. Категории идут от верхнего уровня вниз, адрес подкатегории начинается с адреса родителя. Если из названия ничего не получилось, адрес — `<тип>-<id>`, например `product-42`.

## Карта сайта

| Адрес | Что |
|---|---|
| `/sitemap.xml` | индекс: список частей |
| `/sitemap-<тип>-<страница>.xml` | часть: `home`, `information`, `category`, `product`, `manufacturer`, `topic`, `article` |

В карте только включённые записи магазина, с которого она запрошена (товары — с наступившей датой доступности), без закрытых от индексации полем «Закрыть от индексации», каждая на каждом включённом языке. Адрес строит класс URL витрины, поэтому он тот же, что в ссылках на страницах. Главная для языка по умолчанию — корень магазина, для остальных — адрес языка (`/en-gb`). У товаров и статей есть `lastmod`, у товаров — основная и дополнительные картинки (`image:image`, отключается). В части `other_seo_sitemap_limit` адресов (по умолчанию 10 000, не больше 50 000), он делится на число языков. База читается по 1000 записей.

Готовые части лежат в `system/storage/cache/ocn_seo/sitemap.<магазин>.<тип>.<страница>.xml` и отдаются оттуда `other_seo_sitemap_cache` часов (0 — без кеша). Кнопка «Обновить сейчас», сохранение настроек и удаление расширения очищают кеш.

Файла в корне нет. Сервер передаёт `/sitemap.xml` в `index.php?_route_=sitemap.xml`, OpenCart не находит такой SEO URL и открывает `error/not_found`, а при выключенных ЧПУ — `common/home`. События `ocn_seo_route_not_found` и `ocn_seo_route_home` (`catalog/controller/error/not_found/before`, `catalog/controller/common/home/before` → `extension/ocn_seo/other/seo.route`) подменяют маршрут на `extension/ocn_seo/other/sitemap`. Без ЧПУ адреса карты и частей — `index.php?route=extension/ocn_seo/other/sitemap&type=product&page=1`.

## robots.txt

Отдаётся так же: `/robots.txt` → `extension/ocn_seo/other/robots`, если в корне нет файла `robots.txt` (его сервер отдаёт сам, админка об этом предупреждает). В архиве русской сборки файла нет.

Шаблон — на вкладке robots.txt. Пустая настройка `other_seo_robots` — шаблон по умолчанию из `system/config/seo.php`, он обновляется вместе с расширением. Подстановки:

| Метка | Что |
|---|---|
| `{sitemap}` | адрес карты сайта магазина |
| `{host}` | домен магазина |
| `{service}` | строки `Disallow: /ru-ru/cart$` для ЧПУ корзины, оформления заказа, входа, регистрации, восстановления пароля, кабинета, закладок, сравнения и поиска на каждом языке; без ЧПУ — ничего |

По умолчанию закрыты `route=account/`, `route=checkout/`, поиск, сравнение, страница ошибки и параметры `search`, `tag`, `sort`, `order`, `limit`, `filter_*`; `Clean-param` для utm-меток, yclid, ysclid, gclid, fbclid, openstat и from; в конце — `Sitemap:`.

## Мета-теги

Событие `ocn_seo_meta_before` (`catalog/view/common/header/before` → `extension/ocn_seo/other/meta.before`) меняет данные шапки до вывода, `ocn_seo_meta_after` (`catalog/view/common/header/after` → `meta.after`) вставляет теги сразу после `<base>`. Шаблон шапки темы не меняется.

| Что | Как |
|---|---|
| canonical | OpenCart ставит его товарам, категориям, производителям, акциям и блогу. Расширение заменяет или добавляет: главная — корень магазина (для языка по умолчанию) или адрес языка; информационная страница; статья блога; категория — с полным путём, даже если открыта по части пути; раздел блога — с `topic_id`, и так же его prev и next, где OpenCart раздел теряет |
| Номер страницы | со второй страницы любого списка к title и description добавляется «— страница N» (`text_page` в `catalog/language/*/other/seo.php`) |
| noindex | `<meta name="robots" content="noindex, follow"/>` и заголовок `X-Robots-Tag: noindex, follow`, если маршрут страницы или параметр в адресе есть в списках настроек (`*` в конце — совпадение по началу) или у записи страницы отмечено «Закрыть от индексации» |
| Производитель | мета-теги title, description и keywords из описания производителя, если заполнены |
| Open Graph | `og:type` (product у товара, article у статьи, иначе website), `og:site_name`, `og:title`, `og:description`, `og:url` (canonical), `og:image`, `og:locale` (из локали или кода языка: ru-ru — ru_RU), `twitter:card` (summary_large_image у товара и статьи с картинкой), `twitter:title`, `twitter:description`, `twitter:image`. Картинка — исходный файл товара, категории, производителя или статьи, иначе логотип магазина |

## Микроразметка JSON-LD

События `ocn_seo_jsonld_<страница>` (`catalog/view/<страница>/after` → `extension/ocn_seo/other/jsonld.page`) вставляют `<script type="application/ld+json">` перед `</body>` страниц из `ocn_seo_jsonld_views`: `common/home`, `product/product`, `product/category`, `product/manufacturer_info`, `product/special`, `information/information`, `cms/blog`, `cms/blog_info`.

| Тип | Где | Что |
|---|---|---|
| Product | товар | name, description (без HTML, до 1000 знаков), image (основная и дополнительные), sku (модель), brand, offers, aggregateRating |
| Offer | в Product | цена как на странице: акция или цена, с налогом, если цены показываются с налогом, в валюте посетителя; availability: есть количество — InStock, иначе по статусу 7 InStock, 8 PreOrder, 6 BackOrder, остальные OutOfStock; NewCondition. Пока цены скрыты от гостей (`config_customer_price`), Offer нет |
| AggregateRating | в Product | среднее и число одобренных отзывов, если отзывы включены. Без Offer и рейтинга Product не выводится |
| BreadcrumbList | все страницы выше | по хлебным крошкам страницы; первая (иконка) — название магазина и корень магазина |
| Organization | главная | name, url, logo, telephone, email, address — из настроек магазина |

## Маршрутизатор ЧПУ

OpenCart 4.1 строит адреса со служебными словами и префиксом языка: `/ru-ru/product/iphone`, `/ru-ru/catalog/desktops/mac`. Маршрутизатор расширения даёт адреса без них:

| Страница | Адрес |
|---|---|
| Главная | `/` (основной язык), `/en-gb` (остальные) |
| Категория | `/desktops/mac` — SEO URL категории, он уже содержит путь родителей |
| Товар | `/iphone`, `/smartphone/iphone` (с главной категорией) или `/apple/iphone` (с производителем) |
| Производитель | `/apple` |
| Информационная страница | `/about-us` |
| Раздел и статья блога | `/news`, `/my-article` |
| Служебные страницы | по своим SEO URL с ключом `route`, как в OpenCart: `/cart`, `/login`, `/search?search=…` |
| Страницы без SEO URL | `/?route=…`, на языке не по умолчанию — `/en-gb?route=…` |

Ядро разбирает адрес в `startup/seo_url` ещё до того, как зарегистрированы события, поэтому маршрутизатор запускается из таблицы `oc_startup` (запись `ocn_seo_router`, действие `catalog/extension/ocn_seo/startup/router`). Это штатный механизм OpenCart 4 для расширений: `startup/startup` выполняет такие записи после того, как ядро прочитало адрес, язык, сессию и валюту. Маршрутизатор:

1. Читает адрес заново из `$_GET`: путь разбирается слева направо, с каждого места берётся самое длинное совпадение с SEO URL магазина (`desktops/mac` — одна запись), первая часть может быть кодом или SEO URL языка. `.html` в конце снимается. Часть, которой нет среди SEO URL, — 404 без переадресации. Маршрут — из SEO URL с ключом `route`, иначе по ключу записи: `product_id` — товар, `article_id` — статья, `information_id` — информационная страница, `manufacturer_id` — производитель, `path` — категория, `topic_id` — раздел блога. Если язык адреса не тот, что прочитало ядро, `startup/language` выполняется ещё раз.
2. Заменяет объект `url` в реестре своим, у которого один обработчик ссылок — сам маршрутизатор. Обработчик ядра уходит вместе со старым объектом.
3. Переадресует с кодом 301 на адрес страницы, если она открыта по другому: `index.php?route=…`, старый адрес OpenCart, другой регистр букв, путь другой категории, `page=1`, без `.html` или со слэшем не по настройке. Адрес страницы строится той же функцией, что ссылки, из параметров запроса; параметры, которых нет в пути (utm, yclid, sort…), сохраняются. Не переадресуются POST, AJAX (`X-Requested-With`), маршруты `api/*`, страница ошибки и страницы без SEO URL — в том числе маршруты расширений, для которых нет своего адреса.

У страницы один адрес: в ссылку на товар не попадает `path` (категория, из которой пришли), в ссылку на статью — `topic_id`, `page=1` убирается. Хлебные крошки товара, открытого не из категории, строятся по главной категории (SEO-поля). Ключи и маршруты, которых маршрутизатор не знает (служебные страницы, другие расширения), попадают в путь так же, как у ядра: по своим SEO URL в порядке `sort_order`.

Настройки — вкладка «ЧПУ»:

| Ключ | Что | По умолчанию |
|---|---|---|
| `other_seo_router` | маршрутизатор включён; выключен — адреса OpenCart | 1 |
| `other_seo_url_product` | адрес товара: `short`, `category` (путь главной категории или самой глубокой), `manufacturer` | `short` |
| `other_seo_url_language` | основной язык магазина без префикса | 1 |
| `other_seo_url_suffix` | `''` или `.html` у товаров, информационных страниц и статей | `''` |
| `other_seo_url_slash` | `/` в конце остальных адресов | 0 |
| `other_seo_url_redirect` | 301 на адрес страницы | 1 |
| `other_seo_url_history` | старые SEO URL ведут на новые, см. ниже | 1 |

Маршрутизатор работает, только если в настройках магазина включены ЧПУ. Ссылки, `canonical`, карта сайта и `robots.txt` строятся классом URL, поэтому сразу получают новые адреса. SEO URL ищутся только своего магазина.

Запросы к базе. Ядро ищет SEO URL каждой ссылки отдельным запросом, на меню из 420 категорий это сотни запросов на странице. Маршрутизатор читает пачками:

- ключевые слова маршрутов, языков и ключей других расширений — одним запросом на язык;
- пути и SEO URL всех категорий — двумя запросами при первой ссылке на категорию;
- SEO URL товаров списка — одним запросом: события `ocn_seo_prefetch_products|related|specials` (`catalog/model/catalog/product.getProducts|getRelated|getSpecials/after` → `extension/ocn_seo/startup/router.prefetch`) получают список, как только модель его прочитала, ещё до ссылок. В режиме «с категорией» тем же разом читаются главные категории товаров, в режиме «с производителем» производитель берётся из строки товара;
- остальное запоминается на время запроса.

Замер на 20 000 товаров и 420 категориях (стенд установочного теста в Docker, MySQL 5.7, счётчик товаров в меню выключен):

| Страница | Адреса ядра | Маршрутизатор, короткие | Маршрутизатор, с категорией |
|---|---|---|---|
| Главная | 617 запросов, 504 мс | 133, 320 мс | 141, 312 мс |
| Категория, 100 товаров | 774, 605 мс | 234, 385 мс | 235, 369 мс |
| Товар | 636, 507 мс | 152, 302 мс | 155, 296 мс |
| Поиск, 100 товаров | 1366, 899 мс | 770, 714 мс | 772, 641 мс |

Остальные запросы — ядра (на поиске почти все — список категорий в форме). Поэтому кеша между запросами нет: он прибавил бы сброс при каждом сохранении и не дал бы заметной разницы.

### Правила адресов других расширений

Расширение со своими страницами задаёт им адреса через два события, которые регистрируются как обычные (`setting/event` → `addEvent`, включаются и выключаются в «Расширения → События»):

| Триггер | Вызов | Возвращает |
|---|---|---|
| `catalog/ocn_seo/url/decode` | `decode(array $parts, int $language_id)`: части пути, которые маршрутизатор не нашёл среди SEO URL (`/news/my-item` — `['news', 'my-item']`; префикс языка и найденные части перед ними уже разобраны) | параметры страницы с маршрутом: `['route' => 'extension/news/news.info', 'news_id' => '5']`; `[]`, если адрес не его |
| `catalog/ocn_seo/url/rewrite` | `rewrite(string $route, array $query, int $language_id)`: ссылка, у маршрута которой нет ни своего случая в маршрутизаторе, ни SEO URL | `['path' => 'news/my-item', 'query' => […оставшиеся параметры]]`, по желанию `'leaf' => true` для `.html`; `[]`, если ссылка не его |

Адрес разбирается раньше, чем витрина регистрирует события (`startup/event` идёт после `startup/startup`), поэтому маршрутизатор сам читает эти две строки `oc_event` (один запрос, только если они нужны) и вызывает действия как контроллеры, порядок — по `sort_order`. Префикс языка, `/` в конце и 301 на адрес страницы работают для таких адресов так же, как для остальных.

Пример:

```php
namespace Opencart\Catalog\Controller\Extension\MyNews;
class Url extends \Opencart\System\Engine\Controller {
	public function decode(array $parts, int $language_id): array {
		if (count($parts) == 2 && $parts[0] == 'news' && ctype_digit($parts[1])) {
			return ['route' => 'extension/my_news/news', 'news_id' => $parts[1]];
		}

		return [];
	}

	public function rewrite(string $route, array $query, int $language_id): array {
		if ($route == 'extension/my_news/news' && isset($query['news_id'])) {
			$path = 'news/' . (int)$query['news_id'];

			unset($query['news_id']);

			return ['path' => $path, 'query' => $query];
		}

		return [];
	}
}
```

```php
$this->model_setting_event->addEvent(['code' => 'my_news_decode', 'description' => '', 'trigger' => 'catalog/ocn_seo/url/decode', 'action' => 'extension/my_news/url.decode', 'status' => 1, 'sort_order' => 0]);
$this->model_setting_event->addEvent(['code' => 'my_news_rewrite', 'description' => '', 'trigger' => 'catalog/ocn_seo/url/rewrite', 'action' => 'extension/my_news/url.rewrite', 'status' => 1, 'sort_order' => 0]);
```

## Таблица редиректов

Старый адрес → новый, для переезда с другой CMS или после смены адресов. Вкладка «Редиректы»: включение, форма добавления и правки, таблица с фильтром по части адреса, числом переходов и датой последнего, удаление отмеченных, импорт строк и выгрузка в CSV.

Хранится в `oc_ocn_seo_redirect` (`redirect_id`, `from_url`, `to_url`, `code`, `status`, `hits`, `date_used`, `date_added`). Таблицу создаёт `system/library/redirect.php` при первом обращении; удаление расширения её не трогает.

| Что | Как |
|---|---|
| Когда срабатывает | событие `ocn_seo_redirect` (`catalog/controller/error/not_found/before` → `extension/ocn_seo/other/redirect`): только если страницы по адресу нет, только GET и HEAD. Действующие страницы правилом не перекрыть. Работает и с маршрутизатором, и без него — при включённых ЧПУ |
| Старый адрес | путь от корня магазина или полный URL: домен отбрасывается, путь хранится раскодированным (`/Каталог/Товар.php`), параметры — по алфавиту. Регистр букв и `/` в конце не важны |
| Параметры | правило с параметрами (`?id=5`) срабатывает только на них, в любом порядке; правило без параметров — на путь с любыми, и они переносятся в новый адрес (utm, yclid) |
| `*` в конце | все адреса, которые так начинаются; из нескольких — самое длинное начало. `*` в новом адресе заменяется остатком: `/shop/*` → `/*`, `/news/*` → `https://blog.example.com/*` |
| Новый адрес | путь в магазине (`/iphone`, от корня магазина) или полный URL. Буквы не ASCII кодируются |
| Код | 301 (по умолчанию) или 302 |
| Импорт | строки `старый;новый;код`, разделитель `;`, табуляция или запятая, кавычки как в CSV. Строка заголовка `from;to…` пропускается. Существующий старый адрес получает новый, строки без адресов пропускаются с номерами в сообщении |
| Экспорт | CSV с BOM для Excel: `from;to;code;status;hits;date_used` |

Действия админки идут через `extension/ocn_seo/other/seo.redirect&action=list|save|delete|import|export|log|logDelete`: права группы пользователей уже есть на этот маршрут, сам контроллер — `admin/controller/other/redirect.php`.

## Журнал 404

Адреса магазина, по которым страницы не нашлось: сколько раз их открывали, когда последний раз и откуда пришли. Вкладка «Журнал 404»: включение, таблица с сортировкой по числу переходов или по дате и фильтром по части адреса, удаление отмеченных, очистка. Кнопка в строке переносит адрес в форму на вкладке «Редиректы»; сохранённый или импортированный редирект убирает из журнала свои адреса, правило с `*` — все, что так начинаются.

Пишет то же событие `ocn_seo_redirect`, когда редиректа для адреса нет. Оно идёт после событий карты сайта и `robots.txt` (`sort_order` 10), поэтому их адреса в журнал не попадают. Хранится в `oc_ocn_seo_not_found` (`not_found_id`, `url`, `url_hash`, `hits`, `referer`, `date_added`, `date_last`): путь раскодированный и без параметров запроса, одна строка на адрес без учёта регистра, источник — последний непустой, без `user_token` админки. Раз в сто записей удаляются строки старше 90 дней и всё сверх 10 000 самых свежих. Только GET и HEAD.

## Старые SEO URL

Когда в форме товара, категории, производителя, информационной страницы, статьи или раздела блога меняют SEO URL, старый сохраняется в `oc_ocn_seo_url_history` (`store_id`, `keyword`, `language_id`, `key`, `value`, `date_added`). Маршрутизатор ищет там части адреса, которых нет среди действующих SEO URL, открывает по ним ту же страницу и переадресует на её адрес с кодом 301 (при включённой `other_seo_url_redirect`): `/iphone` → `/iphone-pro`, `/desktops/mac/iphone` → `/iphone-pro`.

- У категории сохраняются и SEO URL подкатегорий: OpenCart переписывает их вместе с ней (`desktops/mac` → `computers/mac`). Перенос категории в другую тоже меняет адреса, и они тоже сохраняются.
- SEO URL, который снова занят (вернули прежний или отдали другой странице), из истории удаляется: действующие всегда важнее.
- Удаление товара или другой страницы удаляет и её старые SEO URL: такие адреса дальше попадают в журнал 404.
- Работает только с маршрутизатором ЧПУ. Выключенная настройка не пишет историю и не ищет по ней.

События `ocn_seo_history_before`, `ocn_seo_history_after` и `ocn_seo_history_delete` (`admin/controller/*.save/before`, `*.save/after`, `*.delete/after` → `extension/ocn_seo/event/history`): до сохранения читают SEO URL страницы, после успешного сохранения сравнивают. Остальные формы отсеиваются по маршруту.

## SEO-поля

| Поле | У кого | Где в админке | На витрине |
|---|---|---|---|
| HTML-тег H1 | товар, категория, производитель, информационная страница, статья и раздел блога | вкладка «Общее», перед мета-тегом title, на каждом языке; у производителя — в блоке описания | заменяет название в `<h1>` страницы |
| Закрыть от индексации | те же | вкладка SEO, сверху | `noindex, follow` и `X-Robots-Tag`, адрес не попадает в карту сайта |
| Главная категория | товар | вкладка «Связи», под категориями; список следует за добавленными и удалёнными категориями | хлебные крошки товара, открытого не из категории, производителя или поиска; без главной — самая глубокая из включённых категорий товара в этом магазине. Отключённый родитель — крошки остаются как в OpenCart |
| Описание, мета-теги title, description, keywords | производитель | вкладка «Общее», блок «Описание производителя» с вкладками языков, редактор как у категории | описание под заголовком на первой странице, мета-теги — в шапке |

Поля хранятся в своих таблицах, в таблицы OpenCart ничего не добавляется:

| Таблица | Что |
|---|---|
| `oc_ocn_seo_item` | `type`, `item_id`, `noindex`, `main_category_id`; строка есть, только если что-то отмечено |
| `oc_ocn_seo_description` | `type`, `item_id`, `language_id`, `meta_h1`, `description`, `meta_title`, `meta_description`, `meta_keyword`; строка есть, только если на языке что-то заполнено |

`type` — `product`, `category`, `manufacturer`, `information`, `article`, `topic`. Установщик OpenCart выполняет только INSERT, поэтому таблицы создаёт `system/library/fields.php` при первом обращении (признак готовности — в кеше `ocn_seo.fields`). Удаление расширения таблицы не трогает: при повторной установке поля возвращаются.

События:

| Код | Триггер | Действие |
|---|---|---|
| `ocn_seo_fields_form_<тип>` | `admin/view/<маршрут>_form/after` | `fields.form`: поля в HTML формы и скрытый признак `ocn_seo_form` |
| `ocn_seo_fields_save_<тип>` | `admin/controller/<маршрут>.save/after` | `fields.save`: сохраняет поля, если форма с признаком сохранилась без ошибок |
| `ocn_seo_fields_delete_<тип>` | `admin/controller/<маршрут>.delete/after` | `fields.delete`: удаляет поля удалённых записей |
| `ocn_seo_fields_editor` | `admin/controller/catalog/manufacturer.form/before` | `fields.editor`: подключает CKEditor к форме производителя |
| `ocn_seo_fields_<страница>` | `catalog/view/<страница>/after` для `ocn_seo_fields_views` | `fields.page`: H1, описание производителя |
| `ocn_seo_fields_breadcrumbs` | `catalog/view/product/product/before` | `fields.breadcrumbs`: крошки товара по главной категории |

Обработчики событий админки лежат в `admin/controller/event/`, а не в `admin/controller/other/`: OpenCart показывает в списке «Расширения → Другие» каждый файл из `admin/controller/other/` как отдельное расширение.

Код `other_seo`:

| Ключ | Что |
|---|---|
| `other_seo_status` | расширение включено |
| `other_seo_autofill` | заполнять пустой SEO URL при сохранении |
| `other_seo_translit` | схема: `simple` или `gost` |
| `other_seo_sitemap_status` | карта сайта включена |
| `other_seo_sitemap_image` | картинки товаров в карте |
| `other_seo_sitemap_limit` | адресов в части, 100–50 000 |
| `other_seo_sitemap_cache` | часов в кеше, 0 — без кеша |
| `other_seo_robots_status` | robots.txt по шаблону |
| `other_seo_robots` | шаблон robots.txt, пусто — по умолчанию |
| `other_seo_canonical` | canonical там, где OpenCart его не ставит или ставит неверно |
| `other_seo_pagination` | «— страница N» в title и description |
| `other_seo_noindex` | noindex по спискам ниже |
| `other_seo_noindex_routes` | маршруты через запятую: `product/search, product/compare, account/*, checkout/*, affiliate/*, information/gdpr*` |
| `other_seo_noindex_params` | параметры адреса через запятую: `sort, order, limit, filter*, search, tag` |
| `other_seo_og` | Open Graph и Twitter Card |
| `other_seo_jsonld` | микроразметка JSON-LD |
| `other_seo_fields` | SEO-поля в формах и на витрине |
| `other_seo_product_breadcrumbs` | крошки товара по главной категории |
| `other_seo_router`, `other_seo_url_*` | маршрутизатор ЧПУ, см. выше |
| `other_seo_redirect` | таблица редиректов |
| `other_seo_not_found` | журнал 404 |

Типы, части карты, шаблон robots.txt, события, запись `oc_startup` и настройки по умолчанию лежат в `system/config/seo.php`. Оттуда их берут расширение и сборка `ocn/re/build.php`, которая записывает их в установочные SQL. При выборе «Установить» расширение включено сразу.

## Файлы

```
ocn_seo.ocmod/
  install.json
  system/config/seo.php
  system/library/translit.php
  system/library/fields.php
  system/library/redirect.php
  admin/controller/other/seo.php
  admin/controller/event/fields.php
  admin/controller/event/redirect.php
  admin/controller/event/history.php
  admin/model/other/seo.php
  admin/model/other/redirect.php
  admin/language/{ru-ru,en-gb}/other/seo.php
  admin/view/template/other/seo.twig
  admin/view/template/other/seo_missing.twig
  admin/view/template/other/seo_redirect.twig
  admin/view/template/other/seo_not_found.twig
  admin/view/template/other/fields_{h1,noindex,category,manufacturer}.twig
  catalog/controller/other/seo.php
  catalog/controller/other/sitemap.php
  catalog/controller/other/robots.php
  catalog/controller/other/jsonld.php
  catalog/controller/other/meta.php
  catalog/controller/other/fields.php
  catalog/controller/other/redirect.php
  catalog/controller/startup/router.php
  catalog/model/other/sitemap.php
  catalog/model/other/url.php
  catalog/language/{ru-ru,en-gb}/other/seo.php
```

## Сборка

Архив для «Расширения → Установщик» появляется рядом с пакетом: `dist/ocn_seo.ocmod.zip`. В корне архива `install.json`, без обёртки `upload/`. Сборщику нужен только каталог `ocn/seo`.

```text
php ocn/seo/build.php
```

Сборщик проверяет код пакета, номер по SemVer и блок `compatibility` в `install.json`, отсутствие ссылок на файлы темы и других пакетов и обязательные файлы архива. Их список — в `build.php`: новый файл пакета добавляйте и туда.
