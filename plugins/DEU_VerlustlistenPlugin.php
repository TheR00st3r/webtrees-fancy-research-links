<?php

declare(strict_types=1);

namespace JustCarmen\Webtrees\Module\FancyResearchLinks\Plugin;

use Fisharebest\Webtrees\I18N;
use JustCarmen\Webtrees\Module\FancyResearchLinks\FancyResearchLinksModule;

class DEU_VerlustlistenPlugin extends FancyResearchLinksModule
{
    public function pluginLabel(): string
    {
        return 'Verlustlisten 1. Weltkrieg';
    }

    public function pluginName(): string
    {
        return strtolower(basename(__FILE__, 'Plugin.php'));
    }

    public function researchArea(): string
    {
        return 'DEU';
    }

    public function researchLink(array $attributes): string
    {
        $name = $attributes['NAME'];

        return 'https://des.genealogy.net/eingabe-verlustlisten/search?lastname=' . $name['surname'] . '&firstname=' . $name['first'];
    }
}
