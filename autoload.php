<?php

declare(strict_types=1);

namespace JustCarmen\Webtrees\Module\FancyResearchLinks;

use Composer\Autoload\ClassLoader;

$loader = new ClassLoader(__DIR__);
$loader->addPsr4('JustCarmen\\Webtrees\\Module\\FancyResearchLinks\\', __DIR__);
$loader->register();
