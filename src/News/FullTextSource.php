<?php

namespace App\News;

/** A source that can read again the full text of one of its entries (for entries saved before articles existed). */
interface FullTextSource
{
    /** @return string|null the HTML of the text, or null when the page has none */
    public function body(string $url): ?string;
}
