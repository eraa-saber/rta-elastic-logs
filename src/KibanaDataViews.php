<?php

namespace Rta\ElasticLogs;

use Illuminate\Support\Facades\Http;

/**
 * Creates the Kibana data view for a log store, so its indices show up in
 * Discover without anyone opening Kibana. One data view per store is enough:
 * its "{prefix}*" pattern already covers every future period's index.
 *
 * Does nothing when elasticsearch.kibana.host is empty.
 */
class KibanaDataViews
{
    public function enabled(): bool
    {
        return (string) config('elasticsearch.kibana.host') !== '';
    }

    /**
     * @return bool true when the data view was created, false when it already existed.
     */
    public function ensureFor(LogSearchService $service): bool
    {
        $title = $service->dataViewPattern();

        if ($this->exists($title)) {
            return false;
        }

        $this->request()->post($this->url('/api/data_views/data_view'), [
            'data_view' => [
                'title' => $title,
                'name' => $service->dataViewName(),
                'timeFieldName' => $service->dataViewTimeField(),
            ],
        ])->throw();

        return true;
    }

    public function exists(string $title): bool
    {
        $views = $this->request()->get($this->url('/api/data_views'))->throw()->json('data_view', []);

        foreach ($views as $view) {
            if (($view['title'] ?? null) === $title) {
                return true;
            }
        }

        return false;
    }

    protected function request()
    {
        $request = Http::acceptJson()
            ->withHeaders(['kbn-xsrf' => 'rta-elastic-logs'])
            ->timeout((int) config('elasticsearch.kibana.timeout', 5));

        $username = config('elasticsearch.kibana.username') ?: config('elasticsearch.username');
        $password = config('elasticsearch.kibana.password') ?: config('elasticsearch.password');

        if ($username) {
            $request = $request->withBasicAuth($username, (string) $password);
        }

        if (! config('elasticsearch.kibana.ssl_verify', config('elasticsearch.ssl_verify'))) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    protected function url(string $path): string
    {
        $base = rtrim((string) config('elasticsearch.kibana.host'), '/');
        $space = trim((string) config('elasticsearch.kibana.space'), '/');

        return $base . ($space !== '' && $space !== 'default' ? "/s/{$space}" : '') . $path;
    }
}
