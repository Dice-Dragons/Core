<?php

declare(strict_types=1);

namespace cv6\Core\Service\Icon;

use cv6\Core\Icon\Provider\IconProviderInterface;
use cv6\Core\Repository\IconProvider as IconProviderRepo;
use XF\App;
use XF\Service\AbstractService;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function max;
use function min;
use function preg_match;
use function preg_replace;
use function preg_split;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strcmp;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function ucwords;
use function usort;

class FrontendPicker extends AbstractService
{
    public const MAX_QUERY_LENGTH = 64;
    public const MAX_PER_PAGE = 48;
    public const DEFAULT_PER_PAGE = 36;

    protected IconProviderRepo $providerRepo;

    public function __construct(App $app)
    {
        parent::__construct($app);
        /** @var IconProviderRepo $providerRepo */
        $providerRepo = $this->repository(IconProviderRepo::class);
        $this->providerRepo = $providerRepo;
    }

    /**
     * @param list<string>|null $restrictIds
     * @return array<string, IconProviderInterface>
     */
    public function getAllowedProviders(?array $restrictIds = null): array
    {
        return $this->providerRepo->getFrontendProviders($restrictIds);
    }

    /**
     * Language-agnostic curated categories (labels are XenForo phrases).
     *
     * @return array<string, array{id: string, phrase: string, icon: string, icons: list<string>, fallbackKeywords: list<string>}>
     */
    public function getCategoryDefinitions(): array
    {
        $categories = [
            'popular' => [
                'id' => 'popular',
                'phrase' => 'cv6_core_icon_picker_cat_popular',
                'icon' => 'fa-star',
                'icons' => [
                    'fa-star', 'fa-heart', 'fa-bookmark', 'fa-flag', 'fa-bolt', 'fa-fire',
                    'fa-crown', 'fa-dragon', 'fa-book', 'fa-folder', 'fa-compass', 'fa-map',
                    'fa-shield-alt', 'fa-gem', 'fa-scroll', 'fa-dice-d20', 'fa-feather-alt', 'fa-magic',
                    'fa-comments', 'fa-users', 'fa-user', 'fa-calendar-alt', 'fa-clock', 'fa-bell',
                    'fa-home', 'fa-globe', 'fa-search', 'fa-tag', 'fa-check-circle', 'fa-lightbulb',
                    'gi-dragon-head', 'gi-broadsword', 'gi-crossed-swords', 'gi-shield', 'gi-scroll-unfurled',
                    'gi-spell-book', 'gi-potion-ball', 'gi-treasure-map', 'gi-crown', 'gi-castle',
                    'gm-star', 'gm-favorite', 'gm-bookmark', 'gm-folder', 'gm-home', 'gm-explore',
                    'lu-star', 'lu-heart', 'lu-bookmark', 'lu-folder', 'lu-compass', 'lu-flame',
                ],
                'fallbackKeywords' => ['star', 'heart', 'book', 'folder', 'home', 'shield'],
            ],
            'rpg' => [
                'id' => 'rpg',
                'phrase' => 'cv6_core_icon_picker_cat_rpg',
                'icon' => 'fa-dragon',
                'icons' => [
                    'fa-dragon', 'fa-dice-d20', 'fa-dice', 'fa-dungeon', 'fa-hat-wizard', 'fa-magic',
                    'fa-scroll', 'fa-book-dead', 'fa-shield-alt', 'fa-crown', 'fa-gem', 'fa-ring',
                    'fa-skull', 'fa-skull-crossbones', 'fa-ghost', 'fa-spider', 'fa-flask', 'fa-fire',
                    'fa-feather-alt', 'fa-chess-knight', 'fa-chess-rook', 'fa-campground', 'fa-coins', 'fa-key',
                    'gi-dragon-head', 'gi-dragon-breath', 'gi-broadsword', 'gi-crossed-swords', 'gi-battle-axe',
                    'gi-bow-arrow', 'gi-shield', 'gi-round-shield', 'gi-helmet', 'gi-wizard-staff',
                    'gi-spell-book', 'gi-scroll-unfurled', 'gi-scroll-quill', 'gi-potion-ball', 'gi-health-potion',
                    'gi-treasure-map', 'gi-chest', 'gi-coins', 'gi-crown', 'gi-castle', 'gi-campfire',
                    'gi-skull-crossed-bones', 'gi-wolf-head', 'gi-twenty-sided-dice',
                    'lu-sword', 'lu-swords', 'lu-shield', 'lu-crown', 'lu-flame', 'lu-wand', 'lu-scroll',
                    'lu-gem', 'lu-skull', 'lu-sparkles', 'lu-dices', 'lu-key',
                    'gm-shield', 'gm-auto_awesome', 'gm-casino', 'gm-castle', 'gm-local_fire_department', 'gm-key',
                ],
                'fallbackKeywords' => ['sword', 'dragon', 'shield', 'magic', 'dice', 'castle', 'skull', 'crown'],
            ],
            'docs' => [
                'id' => 'docs',
                'phrase' => 'cv6_core_icon_picker_cat_docs',
                'icon' => 'fa-folder-open',
                'icons' => [
                    'fa-folder', 'fa-folder-open', 'fa-book', 'fa-book-open', 'fa-file-alt', 'fa-sticky-note',
                    'fa-clipboard', 'fa-list', 'fa-tasks', 'fa-pen', 'fa-edit', 'fa-archive',
                    'fa-inbox', 'fa-tag', 'fa-tags', 'fa-bookmark', 'fa-paperclip', 'fa-link',
                    'fa-calendar-alt', 'fa-clock', 'fa-image', 'fa-photo-video', 'fa-music', 'fa-newspaper',
                    'gi-book-cover', 'gi-open-book', 'gi-scroll-unfurled', 'gi-quill-ink', 'gi-tied-scroll',
                    'gm-folder', 'gm-folder_open', 'gm-menu_book', 'gm-description', 'gm-note', 'gm-edit',
                    'gm-bookmark', 'gm-label', 'gm-calendar_today', 'gm-schedule', 'gm-image', 'gm-link',
                    'lu-folder', 'lu-folder-open', 'lu-book', 'lu-book-open', 'lu-file-text', 'lu-notebook',
                    'lu-clipboard', 'lu-tag', 'lu-bookmark', 'lu-calendar', 'lu-clock', 'lu-image',
                ],
                'fallbackKeywords' => ['folder', 'book', 'file', 'note', 'calendar', 'tag'],
            ],
            'people' => [
                'id' => 'people',
                'phrase' => 'cv6_core_icon_picker_cat_people',
                'icon' => 'fa-users',
                'icons' => [
                    'fa-user', 'fa-users', 'fa-user-friends', 'fa-user-shield', 'fa-user-secret', 'fa-user-crown',
                    'fa-comments', 'fa-comment', 'fa-comment-dots', 'fa-envelope', 'fa-bullhorn', 'fa-handshake',
                    'fa-heart', 'fa-thumbs-up', 'fa-award', 'fa-trophy', 'fa-medal', 'fa-theater-masks',
                    'fa-smile', 'fa-meh', 'fa-frown', 'fa-eye', 'fa-hand-sparkles', 'fa-microphone',
                    'gi-person', 'gi-cowled', 'gi-elf-ear', 'gi-dwarf-face', 'gi-knight-helmet', 'gi-chat-bubble',
                    'gm-person', 'gm-group', 'gm-forum', 'gm-chat', 'gm-mail', 'gm-thumb_up',
                    'gm-emoji_events', 'gm-visibility', 'gm-favorite', 'gm-campaign',
                    'lu-user', 'lu-users', 'lu-message-circle', 'lu-mail', 'lu-trophy', 'lu-award',
                    'lu-heart', 'lu-thumbs-up', 'lu-smile', 'lu-eye', 'lu-megaphone',
                ],
                'fallbackKeywords' => ['user', 'person', 'group', 'chat', 'mail', 'message', 'trophy'],
            ],
            'places' => [
                'id' => 'places',
                'phrase' => 'cv6_core_icon_picker_cat_places',
                'icon' => 'fa-compass',
                'icons' => [
                    'fa-home', 'fa-fort-awesome', 'fa-landmark', 'fa-church', 'fa-city', 'fa-store',
                    'fa-map', 'fa-map-marked-alt', 'fa-map-pin', 'fa-compass', 'fa-globe', 'fa-route',
                    'fa-mountain', 'fa-tree', 'fa-leaf', 'fa-water', 'fa-sun', 'fa-moon',
                    'fa-cloud', 'fa-snowflake', 'fa-fire', 'fa-campground', 'fa-anchor', 'fa-ship',
                    'gi-castle', 'gi-village', 'gi-tower-flag', 'gi-compass', 'gi-treasure-map', 'gi-pine-tree',
                    'gi-mountains', 'gi-campfire', 'gi-sailboat', 'gi-moon', 'gi-sun', 'gi-forest',
                    'gm-home', 'gm-castle', 'gm-location_on', 'gm-map', 'gm-explore', 'gm-public',
                    'gm-forest', 'gm-terrain', 'gm-wb_sunny', 'gm-dark_mode', 'gm-water', 'gm-sailing',
                    'lu-home', 'lu-castle', 'lu-map', 'lu-map-pin', 'lu-compass', 'lu-globe',
                    'lu-mountain', 'lu-trees', 'lu-flame', 'lu-sun', 'lu-moon', 'lu-anchor',
                ],
                'fallbackKeywords' => ['home', 'map', 'compass', 'tree', 'mountain', 'sun', 'moon', 'castle'],
            ],
            'status' => [
                'id' => 'status',
                'phrase' => 'cv6_core_icon_picker_cat_status',
                'icon' => 'fa-flag',
                'icons' => [
                    'fa-check', 'fa-check-circle', 'fa-times', 'fa-times-circle', 'fa-exclamation-triangle', 'fa-exclamation-circle',
                    'fa-info-circle', 'fa-question-circle', 'fa-lock', 'fa-unlock', 'fa-key', 'fa-ban',
                    'fa-eye', 'fa-eye-slash', 'fa-bell', 'fa-flag', 'fa-thumbtack', 'fa-star',
                    'fa-bolt', 'fa-hourglass-half', 'fa-sync', 'fa-cog', 'fa-wrench', 'fa-shield-alt',
                    'gi-padlock', 'gi-key', 'gi-warning-sign', 'gi-check-mark', 'gi-hourglass', 'gi-pin',
                    'gm-check_circle', 'gm-cancel', 'gm-warning', 'gm-info', 'gm-help', 'gm-lock',
                    'gm-lock_open', 'gm-notifications', 'gm-flag', 'gm-push_pin', 'gm-bolt', 'gm-settings',
                    'lu-check', 'lu-check-circle', 'lu-x-circle', 'lu-alert-triangle', 'lu-info', 'lu-help-circle',
                    'lu-lock', 'lu-unlock', 'lu-bell', 'lu-flag', 'lu-pin', 'lu-zap',
                ],
                'fallbackKeywords' => ['check', 'alert', 'warning', 'info', 'lock', 'bell', 'flag', 'pin'],
            ],
        ];

        $context = [
            'categories' => &$categories,
        ];
        \XF::fire('cv6_icon_search_query', [&$context]);

        return $categories;
    }

    /**
     * Browse or search icons for the public frontend icon picker.
     *
     * @param array{
     *     query?: string,
     *     provider?: string,
     *     category?: string,
     *     presets?: list<string>,
     *     restrictProviders?: list<string>|null,
     *     page?: int,
     *     perPage?: int
     * } $options
     * @return array{
     *     items: list<array{value: string, label: string, provider: string, providerTitle: string, html: string}>,
     *     hasMore: bool,
     *     total: int,
     *     page: int,
     *     providers: list<array{id: string, title: string, brandIcon: string, brandColor: string}>,
     *     categories: list<array{id: string, title: string, icon: string}>
     * }
     */
    public function browse(array $options): array
    {
        $query = trim((string) ($options['query'] ?? ''));
        if (strlen($query) > self::MAX_QUERY_LENGTH) {
            $query = substr($query, 0, self::MAX_QUERY_LENGTH);
        }

        $selectedProvider = trim((string) ($options['provider'] ?? 'all'));
        $category = trim((string) ($options['category'] ?? 'popular')) ?: 'popular';
        $presets = is_array($options['presets'] ?? null) ? array_slice($options['presets'], 0, self::MAX_PER_PAGE) : [];
        $restrictProviders = is_array($options['restrictProviders'] ?? null) ? $options['restrictProviders'] : null;
        $page = max(1, (int) ($options['page'] ?? 1));
        $perPage = min(self::MAX_PER_PAGE, max(12, (int) ($options['perPage'] ?? self::DEFAULT_PER_PAGE)));

        $allowedProviders = $this->getAllowedProviders($restrictProviders);

        $targetProviders = $allowedProviders;
        if ($selectedProvider !== '' && $selectedProvider !== 'all' && isset($allowedProviders[$selectedProvider])) {
            $targetProviders = [$selectedProvider => $allowedProviders[$selectedProvider]];
        }

        $categoriesMeta = [];
        $categoryDefs = $this->getCategoryDefinitions();
        foreach ($categoryDefs as $catId => $catDef) {
            $categoriesMeta[] = [
                'id' => $catId,
                'title' => (string) \XF::phrase($catDef['phrase']),
                'icon' => $catDef['icon'],
            ];
        }

        $providersMeta = [];
        foreach ($allowedProviders as $pId => $pObj) {
            $providersMeta[] = [
                'id' => $pId,
                'title' => $pObj->getTitle(),
                'brandIcon' => $pObj->getBrandIcon(),
                'brandColor' => $pObj->getBrandColor(),
            ];
        }

        $rawEntries = [];
        if ($query !== '') {
            $rawEntries = $this->searchAcrossProviders($query, $targetProviders, $page * $perPage + $perPage);
        } elseif ($category === 'presets' && !empty($presets)) {
            $rawEntries = $this->resolveIconList($presets, $targetProviders);
        } else {
            $catDef = $categoryDefs[$category] ?? $categoryDefs['popular'];
            $rawEntries = $this->resolveIconList($catDef['icons'], $targetProviders);

            // If user filtered to a single provider and curated hits are sparse, supplement via category fallback keywords
            if (count($targetProviders) === 1 && count($rawEntries) < 12 && !empty($catDef['fallbackKeywords'])) {
                $seen = [];
                foreach ($rawEntries as $entry) {
                    $seen[$entry['value']] = true;
                }
                foreach ($catDef['fallbackKeywords'] as $kw) {
                    foreach ($this->searchAcrossProviders($kw, $targetProviders, 12) as $hit) {
                        if (!isset($seen[$hit['value']])) {
                            $seen[$hit['value']] = true;
                            $rawEntries[] = $hit;
                        }
                    }
                    if (count($rawEntries) >= $perPage) {
                        break;
                    }
                }
            }
        }

        $total = count($rawEntries);
        $offset = ($page - 1) * $perPage;
        $paged = array_slice($rawEntries, $offset, $perPage);
        $hasMore = ($offset + count($paged)) < $total;

        $items = [];
        foreach ($paged as $entry) {
            /** @var IconProviderInterface $provider */
            $provider = $entry['providerObj'];
            $value = $entry['value'];
            $renderName = $entry['iconName'] ?? $value;
            $variant = $entry['variant'] ?? null;

            $items[] = [
                'value' => $value,
                'label' => $this->formatLabel($value),
                'provider' => $provider->getId(),
                'providerTitle' => $provider->getTitle(),
                'html' => $provider->render($renderName, $variant, ['inline' => true]),
            ];
        }

        return [
            'items' => $items,
            'hasMore' => $hasMore,
            'total' => $total,
            'page' => $page,
            'providers' => $providersMeta,
            'categories' => $categoriesMeta,
        ];
    }

    /**
     * Resolve an explicit list of icon values against allowed providers (e.g. recent or preset icons).
     *
     * @param list<string> $iconValues
     * @param array<string, IconProviderInterface> $providers
     * @return list<array{value: string, variant: string|null, providerObj: IconProviderInterface}>
     */
    public function resolveIconList(array $iconValues, array $providers): array
    {
        $resolved = [];
        $seen = [];

        foreach ($iconValues as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '' || strlen($raw) > 100) {
                continue;
            }

            $matched = $this->matchIconToProviders($raw, $providers);
            if (!$matched) {
                continue;
            }

            $canonical = $matched['value'];
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;
            $resolved[] = $matched;
        }

        return $resolved;
    }

    /**
     * Render a list of icon values into full picker item payloads (e.g. hydrating recent icons from localStorage).
     *
     * @param list<string> $iconValues
     * @param list<string>|null $restrictProviders
     * @return list<array{value: string, label: string, provider: string, providerTitle: string, html: string}>
     */
    public function hydrateIcons(array $iconValues, ?array $restrictProviders = null): array
    {
        $providers = $this->getAllowedProviders($restrictProviders);
        $resolved = $this->resolveIconList(array_slice($iconValues, 0, self::MAX_PER_PAGE), $providers);

        $items = [];
        foreach ($resolved as $entry) {
            /** @var IconProviderInterface $provider */
            $provider = $entry['providerObj'];
            $value = $entry['value'];
            $renderName = $entry['iconName'] ?? $value;

            $items[] = [
                'value' => $value,
                'label' => $this->formatLabel($value),
                'provider' => $provider->getId(),
                'providerTitle' => $provider->getTitle(),
                'html' => $provider->render($renderName, $entry['variant'] ?? null, ['inline' => true]),
            ];
        }

        return $items;
    }

    /**
     * Validate and normalize a frontend-submitted icon value.
     * Returns the normalized safe icon string or null if invalid.
     *
     * @param list<string>|null $restrictProviders
     */
    public function validateIcon(
        string $rawValue,
        bool $allowStyles = true,
        bool $allowModifiers = false,
        ?array $restrictProviders = null
    ): ?string {
        $rawValue = trim($rawValue);
        if ($rawValue === '' || strlen($rawValue) > 100) {
            return null;
        }

        $tokens = preg_split('/\s+/', $rawValue);
        if (!is_array($tokens) || empty($tokens)) {
            return null;
        }

        $allowedProviders = $this->getAllowedProviders($restrictProviders);
        $allowedStyles = (array) ($this->app->options()->cv6CoreFaStyle ?? []);
        $allowedRotations = (array) ($this->app->options()->cv6CoreFaRotation ?? []);
        $allowedAnimations = (array) ($this->app->options()->cv6CoreFaAnimation ?? []);

        $rotationClasses = ['fa-rotate-90', 'fa-rotate-180', 'fa-rotate-270', 'fa-flip-vertical', 'fa-flip-horizontal'];
        $animationClasses = ['fa-spin', 'fa-pulse'];

        $providerStyleMap = [];
        foreach ($allowedProviders as $pId => $provider) {
            foreach (array_keys($provider->getStyles()) as $styleKey) {
                $providerStyleMap[strtolower($styleKey)] = $pId;
            }
        }

        $foundIcon = null;
        $foundProviderId = null;
        $foundStyle = null;
        $foundModifiers = [];

        foreach ($tokens as $token) {
            $tokenLower = strtolower(trim($token));
            if ($tokenLower === '') {
                continue;
            }

            if (isset($providerStyleMap[$tokenLower])) {
                if (!$allowStyles) {
                    return null;
                }
                $styleProviderId = $providerStyleMap[$tokenLower];
                if ($styleProviderId === 'fa' && empty($allowedStyles[$tokenLower])) {
                    return null;
                }
                if ($foundStyle !== null) {
                    return null;
                }
                $foundStyle = $tokenLower;
                continue;
            }

            if (in_array($tokenLower, $rotationClasses, true)) {
                if (!$allowModifiers || empty($allowedRotations[$tokenLower])) {
                    return null;
                }
                $foundModifiers[] = $tokenLower;
                continue;
            }

            if (in_array($tokenLower, $animationClasses, true)) {
                if (!$allowModifiers || empty($allowedAnimations[$tokenLower])) {
                    return null;
                }
                $foundModifiers[] = $tokenLower;
                continue;
            }

            $matched = false;
            foreach ($allowedProviders as $pId => $provider) {
                $prefix = strtolower($provider->getPrefix());
                if ($prefix !== '' && str_starts_with($tokenLower, $prefix)) {
                    if ($provider->isValidIcon($tokenLower)) {
                        if ($foundIcon !== null) {
                            return null;
                        }
                        $foundIcon = $tokenLower;
                        $foundProviderId = $pId;
                        $matched = true;
                        break;
                    }
                }
            }

            if (!$matched) {
                return null;
            }
        }

        if ($foundIcon === null || $foundProviderId === null) {
            return null;
        }

        if ($foundStyle !== null && ($providerStyleMap[$foundStyle] ?? null) !== $foundProviderId) {
            return null;
        }

        $parts = [];
        if ($foundStyle !== null) {
            $parts[] = $foundStyle;
        }
        $parts[] = $foundIcon;
        foreach (array_unique($foundModifiers) as $mod) {
            $parts[] = $mod;
        }

        return implode(' ', $parts);
    }

    /**
     * Format a technical icon class string (e.g. "gi-dragon-head", "fas fa-book-open")
     * into a clean human-readable label (e.g. "Dragon Head", "Book Open").
     */
    public function formatLabel(string $iconValue): string
    {
        $iconValue = trim($iconValue);
        if ($iconValue === '') {
            return '';
        }

        $allProviders = $this->providerRepo->getAllProviders();
        $styleTokens = ['fa', 'fas', 'far', 'fal', 'fad', 'fab'];
        $prefixes = [];
        foreach ($allProviders as $provider) {
            $prefix = strtolower($provider->getPrefix());
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
            foreach (array_keys($provider->getStyles()) as $styleKey) {
                $styleTokens[] = strtolower($styleKey);
            }
        }
        $styleTokens = array_unique($styleTokens);

        $tokens = preg_split('/\s+/', $iconValue) ?: [];
        $iconToken = '';
        foreach ($tokens as $token) {
            $lower = strtolower($token);
            if (in_array($lower, $styleTokens, true)) {
                continue;
            }
            if (preg_match('/^fa-(spin|pulse|rotate-\d+|flip-\w+|xs|sm|lg|\d+x|fw)$/i', $lower)) {
                continue;
            }
            $iconToken = $lower;
            break;
        }

        if ($iconToken === '') {
            return '';
        }

        foreach ($prefixes as $prefix) {
            if (str_starts_with($iconToken, $prefix)) {
                $iconToken = substr($iconToken, strlen($prefix));
                break;
            }
        }

        $label = (string) preg_replace('/[-_]+/', ' ', $iconToken);
        return ucwords(trim($label));
    }

    /**
     * @param array<string, IconProviderInterface> $providers
     * @return list<array{value: string, variant: string|null, providerObj: IconProviderInterface}>
     */
    protected function searchAcrossProviders(string $query, array $providers, int $maxResults): array
    {
        $queryLower = strtolower(trim($query));
        $searchTerms = [$queryLower];

        $context = [
            'query' => $queryLower,
            'terms' => &$searchTerms,
        ];
        \XF::fire('cv6_icon_search_query', [&$context]);

        $searchTerms = array_values(array_unique(array_filter(array_map(
            static fn($t): string => strtolower(trim((string) $t)),
            $searchTerms
        ), static fn(string $t): bool => strlen($t) >= 2)));

        if (empty($searchTerms)) {
            return [];
        }

        // If user explicitly pasted a provider prefix (e.g. "gi-dragon"), narrow to that provider
        $effectiveProviders = $providers;
        foreach ($providers as $pId => $provider) {
            $prefix = strtolower($provider->getPrefix());
            if ($prefix !== '' && str_starts_with($queryLower, $prefix)) {
                $effectiveProviders = [$pId => $provider];
                break;
            }
        }

        $limitPerProvider = max(24, min(60, $maxResults));
        $scored = [];
        $seen = [];

        foreach ($searchTerms as $termIndex => $term) {
            $termPenalty = $termIndex === 0 ? 0 : 10;

            foreach ($effectiveProviders as $provider) {
                $prefix = strtolower($provider->getPrefix());
                $cleanTerm = ($prefix !== '' && str_starts_with($term, $prefix))
                    ? substr($term, strlen($prefix))
                    : $term;

                if (strlen($cleanTerm) < 2) {
                    continue;
                }

                $hits = $provider->search($term, $limitPerProvider);
                foreach ($hits as $hit) {
                    $iconValue = (string) ($hit['icon'] ?? $hit['id'] ?? '');
                    if ($iconValue === '') {
                        continue;
                    }
                    if ($prefix !== '' && !str_starts_with(strtolower($iconValue), $prefix)) {
                        $iconValue = $prefix . $iconValue;
                    }

                    $canonical = strtolower($iconValue);
                    $bareName = $prefix !== '' && str_starts_with($canonical, $prefix)
                        ? substr($canonical, strlen($prefix))
                        : $canonical;

                    if ($bareName === $cleanTerm) {
                        $score = 100 - $termPenalty;
                    } elseif (str_starts_with($bareName, $cleanTerm)) {
                        $score = 80 - $termPenalty;
                    } elseif (str_contains($bareName, $cleanTerm)) {
                        $score = 60 - $termPenalty;
                    } else {
                        $score = 40 - $termPenalty;
                    }

                    // Prefer brand variant only if explicitly a brand icon in FA
                    $variant = null;
                    if ($provider->getId() === 'fa' && ($hit['variant'] ?? '') === 'brands') {
                        $variant = 'fab';
                        $canonical = 'fab ' . $canonical;
                    }

                    if (!isset($seen[$canonical]) || $score > $scored[$seen[$canonical]]['score']) {
                        $entry = [
                            'value' => $canonical,
                            'variant' => $variant,
                            'providerObj' => $provider,
                            'score' => $score,
                            'bareName' => $bareName,
                        ];

                        if (isset($seen[$canonical])) {
                            $scored[$seen[$canonical]] = $entry;
                        } else {
                            $seen[$canonical] = count($scored);
                            $scored[] = $entry;
                        }
                    }
                }
            }
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            return strcmp($a['bareName'], $b['bareName']);
        });

        return array_map(static fn(array $e): array => [
            'value' => $e['value'],
            'variant' => $e['variant'],
            'providerObj' => $e['providerObj'],
        ], $scored);
    }

    /**
     * @param array<string, IconProviderInterface> $providers
     * @return array{value: string, variant: string|null, providerObj: IconProviderInterface}|null
     */
    protected function matchIconToProviders(string $rawIcon, array $providers): ?array
    {
        $tokens = preg_split('/\s+/', trim($rawIcon)) ?: [];
        $foundStyle = null;
        $foundIcon = null;
        $foundProvider = null;

        foreach ($tokens as $token) {
            $lower = strtolower(trim($token));
            if ($lower === '') {
                continue;
            }

            foreach ($providers as $provider) {
                $prefix = strtolower($provider->getPrefix());
                if ($prefix !== '' && str_starts_with($lower, $prefix) && $provider->isValidIcon($lower)) {
                    $foundIcon = $lower;
                    $foundProvider = $provider;
                    break 2;
                }
            }
        }

        if ($foundIcon === null || $foundProvider === null) {
            return null;
        }

        $providerStyles = array_map('strtolower', array_keys($foundProvider->getStyles()));
        foreach ($tokens as $token) {
            $lower = strtolower(trim($token));
            if (in_array($lower, $providerStyles, true)) {
                $foundStyle = $lower;
                break;
            }
        }

        $value = $foundStyle !== null ? ($foundStyle . ' ' . $foundIcon) : $foundIcon;

        return [
            'value' => $value,
            'iconName' => $foundIcon,
            'variant' => $foundStyle,
            'providerObj' => $foundProvider,
        ];
    }
}
