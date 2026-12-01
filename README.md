# rta/elastic-logs

Elasticsearch logs for Laravel in one line. You don't need a class, a config entry, or a setup command. The first write to a store creates its index template, its index and its Kibana data view.

```php
ElasticLog::write('user_actions', ['action' => 'invoice.deleted', 'invoice_id' => 55]);
```

## Install

```bash
composer config repositories.elastic-logs vcs https://github.com/eraa-saber/rta-elastic-logs
composer require "rta/elastic-logs:^1.2"
php artisan elastic-logs:install
```

The installer publishes `config/elasticsearch.php` and adds any missing keys to `.env`. Set the password, then clear the config cache:

```env
ELASTIC_HOST=https://localhost:9200
ELASTIC_USERNAME=elastic
ELASTIC_PASSWORD=your-password
KIBANA_HOST=http://localhost:5601
```

```bash
php artisan config:clear
```

That's the whole setup.

## Write logs

```php
use Rta\ElasticLogs\Facades\ElasticLog;

ElasticLog::write('user_actions', [
    'action'   => 'invoice.deleted',       // keyword, for filtering
    'message'  => 'Deleted invoice #55',   // full text
    'status'   => 200,
    'request'  => $request->all(),         // stored as JSON text
    'response' => $response->json(),
    'invoice_id' => 55,                    // any other key goes under "data"
]);
```

Other ways to call it:

```php
\ElasticLog::write('user_actions', [...]);   // global alias, no import
elastic_log('user_actions', [...]);          // helper function
ElasticLog::write([...]);                    // default store (ELASTIC_LOGS_DEFAULT_STORE, app_logs)
```

What happens on each write:

- **Store name.** Any name works. It is normalised to a valid index name, so `"User Actions"`, `"userActions"` and `"user-actions"` all become `user_actions`. The index is `user_actions-2026.12` with the default monthly rotation.
- **Added automatically.** `created_at`, `level` (`info` unless given), `app` and `env`. In an HTTP request it also adds `user_id`, `user_name`, `ip`, `method`, `url` and `user_agent`. Pass any of these to override them.
- **Hidden.** The values of keys like `password`, `token`, `authorization` and `api_key` become `********` at any depth, including inside `request` and `response`. The list is `hidden_keys` in the config.
- **Never breaks the request.** If Elasticsearch is down or the name is invalid, `write()` returns `false` and writes a warning to `laravel.log`.
- **Fixed mapping for every store.** The fields above are typed, and everything else goes into `data`, a `flattened` field. You can log any payload with any shape, and the same key can be a number in one log and text in another, without errors and without the mapping growing.

## Kibana

When `KIBANA_HOST` is set, the first write to a store also creates its data view, `user_actions,user_actions-*`, with `created_at` as the time field. Open **Discover** and pick it.

If Kibana is down, the log is still written. The data view is retried at most once every 10 minutes, so requests never wait on Kibana. Kibana uses the `ELASTIC_*` credentials unless `KIBANA_USERNAME` and `KIBANA_PASSWORD` are set.

## Read logs

```php
ElasticLog::search('user_actions', 'invoice.deleted');  // free text, best matches first
ElasticLog::search('user_actions');                     // latest 50
ElasticLog::store('user_actions')->indices();           // existing indices
```

## Settings (.env)

| Key | Default | What it does |
|---|---|---|
| `ELASTIC_LOGS_ROTATION` | `monthly` | `daily`, `monthly`, `yearly` or `single` (see below) |
| `ELASTIC_LOGS_DEFAULT_STORE` | `app_logs` | Store used by `ElasticLog::write([...])` |
| `ELASTIC_LOGS_PREFIX` | empty | Prepended to every index, e.g. `rta` gives `rta_user_actions-2026.12`. Set it when several projects share one Elasticsearch |
| `ELASTIC_LOGS_QUEUE` | `false` | `true` sends writes through the queue, so requests never wait for Elasticsearch. Needs a running queue worker |
| `ELASTIC_LOGS_MAX_TEXT_LENGTH` | `20000` | Cuts `request`, `response` and `message` (`0` = no limit) |
| `KIBANA_HOST` | empty | Kibana URL. When empty, no data views are created |

## Rotation

| Value | Index name | Use when |
|---|---|---|
| `daily` | `user_actions-2026.12.01` | Very high volume only. Many small indices weigh on the cluster |
| `monthly` (default) | `user_actions-2026.12` | Most cases |
| `yearly` | `user_actions-2026` | Moderate volume |
| `single` | `user_actions` | Low volume; no period deletes |

To override the rotation for one store, add it to `rotations` in `config/elasticsearch.php`:

```php
'rotations' => [
    'user_actions' => 'yearly',
],
```

Changing the rotation is safe. Search, the template, the Kibana data view and `--older-than` cover both `{name}` and `{name}-*`, so logs written under the old rotation stay visible.

## Commands

Every command takes `--store=<name>` for a store written with `ElasticLog::write()`, or `--type=<key>` for a custom service.

| Command | What it does |
|---|---|
| `elastic-logs:install [--with-example]` | Publishes the config and adds the `.env` keys. `--with-example` also publishes an example custom service |
| `elasticsearch:create-logs-index --store=X` | Optional. Registers the template and creates the current index and the Kibana data view now, e.g. to check the connection after a deploy. Writes do this on their own |
| `elasticsearch:delete-logs-month <period> --store=X` | Deletes one period: `2026-12-01`, `2026-12` or `2026`, depending on the rotation. Refused for `single` |
| `elasticsearch:delete-logs-month --older-than=6 --store=X` | Deletes every log older than N months. A dated index is dropped only when its whole period is past the cutoff; the `single` index is trimmed by `created_at` |
| `elasticsearch:delete-logs-month --list --store=X` | Lists the existing indices |
| `elasticsearch:backfill-logs --type=X [--chunk=500]` | Copies rows from the SQL tables in `log_types.X.tables` into Elasticsearch |

## Custom services (advanced)

Most stores don't need this. Use a custom service only when a store needs its own mapping or a backfill from SQL tables.

1. `php artisan elastic-logs:install --with-example` publishes `app/Services/Elasticsearch/ExampleLogsSearchService.php`. Rename it, then fill in `indexConfigKey()`, `mapping()`, `searchableFields()` and `toDocument()`.
2. Add its prefix and type to `config/elasticsearch.php`:

```php
'payment_logs_index' => env('ELASTIC_PAYMENT_LOGS_INDEX', 'payment_logs'),

'log_types' => [
    'payment' => [
        'service' => \App\Services\Elasticsearch\PaymentLogsSearchService::class,
        'tables' => ['live' => 'payment_logs'],
    ],
],
```

3. Use it: `app(PaymentLogsSearchService::class)->indexNew([...])`. Like a dynamic store, it registers its template and Kibana data view the first time it is used. Wrap the call in `try/catch`, since custom `indexNew()` methods throw when Elasticsearch is down.

When you change a custom mapping, the cached template is replaced on the next use. The new mapping applies from the next new index.

## Upgrading

**From v1.1.** Nothing breaks.

- The Kibana data view pattern is now `{name},{name}-*` instead of `{name}*`, so `user` no longer pulls in `user_actions`. The old `{name}*` views still work, and you can delete them in Kibana.
- `elastic-logs:install` no longer publishes the example service unless you pass `--with-example`.
- Custom services now set themselves up on first use, so `create-logs-index` is optional for them too.

**From v1.0.** `MonthlyLogSearchService` still works and behaves as before with the default `monthly` rotation. New code should extend `Rta\ElasticLogs\LogSearchService`, which uses `indices()`, `deletePeriod()` and `deleteOlderThan()` in place of `monthlyIndices()`, `deleteMonth()` and `deleteMonthsOlderThan()`.

## Releasing

```bash
git tag v1.2.0
git push origin v1.2.0
```

Apps then pick it up with `composer update rta/elastic-logs`.
