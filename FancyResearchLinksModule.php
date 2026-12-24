<?php

declare(strict_types=1);

namespace JustCarmen\Webtrees\Module\FancyResearchLinks;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\I18N\Translation;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleSidebarInterface;
use Fisharebest\Webtrees\Module\ModuleSidebarTrait;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Locale;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_walk_recursive;
use function basename;
use function explode;
use function fopen;
use function glob;
use function implode;
use function in_array;
use function is_file;
use function redirect;
use function strcasecmp;
use function str_replace;
use function strtr;
use function uasort;
use function uksort;
use function view;

use const ARRAY_FILTER_USE_KEY;

class FancyResearchLinksModule extends AbstractModule implements ModuleCustomInterface, ModuleConfigInterface, ModuleSidebarInterface
{
    use ModuleCustomTrait;
    use ModuleConfigTrait;
    use ModuleSidebarTrait;

    /**
     * @var string
     */
    public const CUSTOM_VERSION = '2.6.1-webtrees-2.3';

    /**
     * @var string
     */
    public const CUSTOM_AUTHOR = 'JustCarmen';

    /**
     * @var string
     */
    private const GITHUB_REPO = 'TheR00st3r/webtrees-fancy-research-links';

    /**
     * @var string
     */
    public const CUSTOM_SUPPORT_URL = 'https://github.com/' . self::GITHUB_REPO;


    // The codes of the research areas, and the codes that PHP uses for the names of countries.
    private const array COUNTRIES = [
        'AUS' => 'AU',
        'BEL' => 'BE',
        'BGR' => 'BG',
        'CAN' => 'CA',
        'DEU' => 'DE',
        'DNK' => 'DK',
        'FRA' => 'FR',
        'GBR' => 'GB',
        'IRL' => 'IE',
        'ITA' => 'IT',
        'NLD' => 'NL',
        'NZL' => 'NZ',
        'POL' => 'PL',
        'RUS' => 'RU',
        'UKR' => 'UA',
        'USA' => 'US',
    ];

    /** @var array<string,FancyResearchLinksModule>|null */
    private array|null $plugins = null;

    /**
     * How should this module be identified in the control panel, etc.?
     *
     * @return string
     */
    public function title(): string
    {
        return I18N::translate('Fancy Research Links');
    }

    /**
     * A sentence describing what this module does.
     *
     * @return string
     */
    public function description(): string
    {
        return I18N::translate('A sidebar tool to provide quick links to popular research web sites.');
    }

    /**
     * Bootstrap.  This function is called on *enabled* modules.
     * It is a good place to register routes and views.
     *
     * @return void
     */
    public function boot(): void
    {
        // Register a namespace for our views.
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
    }

    /**
     * Where does this module store its resources
     *
     * @return string
     */
    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    public function customModuleAuthorName(): string
    {
        return self::CUSTOM_AUTHOR;
    }

    public function customModuleVersion(): string
    {
        return self::CUSTOM_VERSION;
    }

    public function customModuleSupportUrl(): string
    {
        return self::CUSTOM_SUPPORT_URL;
    }

    public function getAdminAction(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse($this->name() . '::settings', [
            'areas'           => $this->pluginsByArea(),
            'enabled_plugins' => $this->enabledPlugins(),
            'expand_sidebar'  => (bool) $this->getPreference('expand-sidebar'),
            'expanded_area'   => $this->expandedArea(),
            'module'          => $this,
            'target_blank'    => (bool) $this->getPreference('target-blank', '1'),
            'title'           => $this->title(),
        ]);
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $params = Validator::parsedBody($request);

        $this->setPreference('enabled-plugins', implode(', ', $params->list('enabled-plugins')) ?: 'none');
        $this->setPreference('expanded-area', $params->isInArray(array_keys($this->pluginsByArea()))->string('expanded-area'));
        $this->setPreference('expand-sidebar', (string) (int) $params->boolean('expand-sidebar', false));
        $this->setPreference('target-blank', (string) (int) $params->boolean('target-blank', false));

        FlashMessages::addMessage(I18N::translate('The preferences for the module “%s” have been updated.', $this->title()), 'success');

        return redirect($this->getConfigLink());
    }

    /**
     * The text that appears on the sidebar's title.
     *
     * @return string
     */
    public function sidebarTitle(Individual $individual): string
    {
        return view($this->name() . '::sidebar-header', [
            'module'   => $this,
            'is_admin' => Auth::isAdmin(),
        ]);
    }

    /**
     * The default position for this sidebar.  It can be changed in the control panel.
     *
     * @return int
     */
    public function defaultSidebarOrder(): int
    {
        return 1;
    }

    /**
     * Does this sidebar have anything to display for this individual?
     *
     * @param Individual $individual
     *
     * @return bool
     */
    public function hasSidebarContent(Individual $individual): bool
    {
        return true;
    }

    /**
     * Load this sidebar synchronously.
     *
     * @param Individual $individual
     *
     * @return string
     */
    public function getSidebarContent(Individual $individual): string
    {
        $enabled = $this->enabledPlugins();
        $areas   = [];

        foreach ($this->pluginsByArea() as $area => $plugins) {
            $plugins = array_filter($plugins, static fn (string $name): bool => in_array($name, $enabled, true), ARRAY_FILTER_USE_KEY);

            if ($plugins !== []) {
                $areas[$area] = $plugins;
            }
        }

        return view($this->name() . '::sidebar', [
            'areas'          => $areas,
            'attributes'     => $this->getAttributes($individual),
            'expand_sidebar' => (bool) $this->getPreference('expand-sidebar') && Auth::isEditor($individual->tree()),
            'module'         => $this,
            'target_blank'   => (bool) $this->getPreference('target-blank', '1'),
        ]);
    }

    /**
     * Additional/updated translations.
     *
     * @param string $language
     *
     * @return array
     */
    public function customTranslations(string $language): array
    {
        foreach ([$language, explode('-', $language)[0]] as $name) {
            $file = $this->resourcesFolder() . 'lang/' . basename($name) . '.po';

            if (is_file($file)) {
                return Translation::fromPoStream(fopen($file, 'rb'))->toArray();
            }
        }

        return [];
    }

    /**
     * All links, sorted by their labels.
     *
     * @return array<string,FancyResearchLinksModule>
     */
    private function getPlugins(): array
    {
        if ($this->plugins === null) {
            $this->plugins = [];

            foreach ([...glob(__DIR__ . '/plugins/*Plugin.php'), ...glob(__DIR__ . '/plugins/MyPlugins/*Plugin.php')] as $filename) {
                $class  = __NAMESPACE__ . '\\Plugin\\' . basename($filename, '.php');
                $plugin = new $class();

                $this->plugins[$plugin->pluginName()] = $plugin;
            }

            uasort($this->plugins, static fn (FancyResearchLinksModule $x, FancyResearchLinksModule $y): int => strcasecmp($x->pluginLabel(), $y->pluginLabel()));
        }

        return $this->plugins;
    }

    /**
     * The expanded area is first.
     *
     * @return array<string,array<string,FancyResearchLinksModule>>
     */
    private function pluginsByArea(): array
    {
        $areas = [];

        foreach ($this->getPlugins() as $name => $plugin) {
            $areas[$plugin->researchArea()][$name] = $plugin;
        }

        uksort($areas, fn (string $x, string $y): int => strcasecmp($this->areaName($x), $this->areaName($y)));

        $expanded = $this->expandedArea();

        return array_key_exists($expanded, $areas) ? [$expanded => $areas[$expanded]] + $areas : $areas;
    }

    /**
     * Until the administrator chooses something else, show international links, and those for the language of the user.
     *
     * @return array<string>
     */
    private function enabledPlugins(): array
    {
        $enabled = $this->getPreference('enabled-plugins');

        if ($enabled !== '') {
            return explode(', ', $enabled);
        }

        $areas = ['INT', $this->languageArea()];

        return array_keys(array_filter($this->getPlugins(), static fn (FancyResearchLinksModule $plugin): bool => in_array($plugin->researchArea(), $areas, true)));
    }

    private function expandedArea(): string
    {
        return $this->getPreference('expanded-area', $this->languageArea());
    }

    private function languageArea(): string
    {
        return match (explode('-', I18N::languageTag())[0]) {
            'bg'    => 'BGR',
            'da'    => 'DNK',
            'de'    => 'DEU',
            'fr'    => 'FRA',
            'it'    => 'ITA',
            'nl'    => 'NLD',
            'pl'    => 'POL',
            'ru'    => 'RUS',
            'uk'    => 'UKR',
            default => 'INT',
        };
    }

    public function areaName(string $area): string
    {
        return match (true) {
            $area === 'INT'                             => I18N::translate('International'),
            $area === 'NIR'                             => 'Northern Ireland',
            array_key_exists($area, self::COUNTRIES)    => Locale::getDisplayRegion('-' . self::COUNTRIES[$area], I18N::languageTag()),
            default                                     => $area,
        };
    }

    /**
     * Make the attributes array for use in the plugins.
     *
     * @param Individual $individual
     *
     * @return array
     */
    public function getAttributes(Individual $individual): array
    {
        $all_names  = $individual->getAllNames();
        $name       = $all_names[0];

        // Some names do not have a prefix or slashes.
        $name['surname'] = $name['surname'] ?: $name['surn'];
        // Lists of names, such as “Elizabeth, Alexandra”
        $name['givn'] = str_replace(',', '', $name['givn']);

        // add some custom name attributes
        $name['first']  = explode(" ", $name['givn'])[0];
        $name['prefix'] = trim(str_replace($name['surn'], '', $name['surname']));
        $name['fullNN'] = trim(strip_tags(str_replace('@N.N.', '', $name['fullNN'])));

        // extract the Marriage name
        $name['msurname'] = '';
        if (count($all_names) > 1) {
            foreach ($all_names as $names) {
                if ($names['type'] === '_MARNM') {
                    $name['msurname'] = $names['surname'];
                    break;
                }
            }
        }

        $gender = $individual->sex()->value;

        // support all birth (birt, chr, bapm) and death events (deat, buri, crem)
        $gedcom_events = array_merge(Gedcom::BIRTH_EVENTS, Gedcom::DEATH_EVENTS);

        $year = [];
        $place = [];
        $country = [];

        foreach ($gedcom_events as $event) {

            // The Gregorian calendar is the most common calendar in the world so we set it as default (like in webtrees)
            // Do not add a suffix for the default calendar
            $year[$event] = '';

            // Add other calendars for plugins that support them
            $year[$event . "_julian"] = '';
            $year[$event . "_jewish"] = '';
            $year[$event . "_french"] = '';
            $year[$event . "_hijri"] = '';
            $year[$event . "_jalali"] = '';

            $place[$event] = '';
            $country[$event] = '';

            $edates = $individual->getAllEventDates([$event]);

            if ($edates !== []) {
                foreach ($edates as $edate) {
                    $dateTmp = $edate->minimumDate();
                    // Set Gregorian calendar as default.
                    $year[$event] = $dateTmp->convertToCalendar("gregorian")->year() ?: '';
                    $year[$event . "_julian"] = $dateTmp->convertToCalendar("julian")->year() ?: '';
                    $year[$event . "_jewish"] = $dateTmp->convertToCalendar("jewish")->year() ?: '';
                    $year[$event . "_french"] = $dateTmp->convertToCalendar("french")->year() ?: '';
                    $year[$event . "_hijri"] = $dateTmp->convertToCalendar("hijri")->year() ?: '';
                    $year[$event . "_jalali"] = $dateTmp->convertToCalendar("jalali")->year() ?: '';
                }
            }

            $eplaces = $individual->getAllEventPlaces([$event]);

            if ($eplaces !== []) {
                foreach ($eplaces as $eplace) {
                    $place[$event] = strip_tags($eplace->placeName());
                    $country[$event] = strip_tags((string) $eplace->lastParts(1)->first());
                }
            }
        }

        $attributes = array(
            'NAME'      => $name,
            'YEAR'      => $year,
            'PLACE'     => $place,
            'COUNTRY'   => $country,
            'SEX'       => $gender
        );

        // These characters have a special meaning in a URL.
        array_walk_recursive($attributes, static function (&$value): void {
            $value = strtr((string) $value, ['&' => ' ', '#' => ' ', '?' => ' ', '+' => ' ', '%' => ' ']);
        });

        return $attributes;
    }
}
