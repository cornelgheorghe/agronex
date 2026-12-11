<?php

namespace App\News;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.news_source')]
interface NewsSource
{
    /** Short key stored with each item, e.g. "apia". */
    public function key(): string;

    /** Name shown to visitors. */
    public function label(): string;

    /**
     * The latest entries, newest first.
     *
     * @param callable(string): bool $isKnown true for a URL already stored, so a
     *                                        source that needs one request per entry
     *                                        can skip it
     *
     * @return list<NewsItem>
     */
    public function fetch(callable $isKnown): array;
}
