# ocn_seo

Расширение «SEO» (Расширения → Расширения, тип «Другие») для OpenCart 4.1.0.4. Пока в нём SEO URL из названий: пустое поле заполняется транслитом при сохранении, а пустые адреса готового каталога — одной кнопкой. Всё работает на событиях, ядро и шаблоны не меняются.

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

## Настройки

Код `other_seo`:

| Ключ | Что |
|---|---|
| `other_seo_status` | расширение включено |
| `other_seo_autofill` | заполнять пустой SEO URL при сохранении |
| `other_seo_translit` | схема: `simple` или `gost` |

Типы, события и настройки по умолчанию лежат в `system/config/seo.php`. Оттуда их берут расширение и сборка `ocn/re/build.php`, которая в русской сборке пишет те же строки в установочные SQL: расширение установлено и включено сразу.

## Файлы

```
ocn_seo.ocmod/
  install.json
  system/config/seo.php
  system/library/translit.php
  admin/controller/other/seo.php
  admin/model/other/seo.php
  admin/language/{ru-ru,en-gb}/other/seo.php
  admin/view/template/other/seo.twig
  admin/view/template/other/seo_missing.twig
```

Архив для «Расширения → Установщик»: содержимое `ocn_seo.ocmod/` в zip с именем `ocn_seo.ocmod.zip`.
