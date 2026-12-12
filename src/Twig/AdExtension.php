<?php

namespace App\Twig;

use App\Ads\AdFormats;
use App\Ads\AdServer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Ads sold directly, for templates/_ad.html.twig and the advertising pages. */
final class AdExtension extends AbstractExtension
{
    public function __construct(private AdServer $server)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ad_pick', $this->server->pick(...)),
            new TwigFunction('ad_formats', static fn () => AdFormats::SLOTS),
            new TwigFunction('ad_sections', static fn () => AdFormats::SECTIONS),
            new TwigFunction('ad_size', AdFormats::sizeLabel(...)),
        ];
    }
}
