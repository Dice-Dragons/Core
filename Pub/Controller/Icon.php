<?php

declare(strict_types=1);

namespace cv6\Core\Pub\Controller;

use cv6\Core\Repository\IconProvider as IconProviderRepo;
use cv6\Core\Service\Icon\FrontendPicker as FrontendPickerService;
use XF\Mvc\Reply\AbstractReply;
use XF\Pub\Controller\AbstractController;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;
use function trim;

class Icon extends AbstractController
{
    public function actionPickerBrowse(): AbstractReply
    {
        $this->assertRegistrationRequired();

        $query = $this->filter('q', 'str');
        $provider = $this->filter('provider', 'str') ?: 'all';
        $category = $this->filter('category', 'str') ?: 'popular';
        $presetsRaw = $this->filter('presets', 'str');
        $restrictRaw = $this->filter('restrict_providers', 'str');
        $recentRaw = $this->filter('recent', 'str');
        $page = $this->filter('page', 'uint') ?: 1;
        $perPage = $this->filter('per_page', 'uint') ?: FrontendPickerService::DEFAULT_PER_PAGE;

        $presets = $this->parseCsvParam($presetsRaw);
        $restrictProviders = $this->parseCsvParam($restrictRaw);

        /** @var FrontendPickerService $pickerService */
        $pickerService = $this->service(FrontendPickerService::class);

        if ($category === 'recent' && trim($query) === '') {
            $recentList = $this->parseCsvParam($recentRaw);
            $effectiveRestrict = ($provider !== '' && $provider !== 'all')
                ? [$provider]
                : ($restrictProviders ?: null);
            $items = $pickerService->hydrateIcons($recentList, $effectiveRestrict);
            $meta = $pickerService->browse([
                'query' => '',
                'provider' => $provider,
                'category' => 'popular',
                'restrictProviders' => $restrictProviders ?: null,
                'page' => 1,
                'perPage' => 12,
            ]);
            $result = [
                'items' => $items,
                'hasMore' => false,
                'total' => count($items),
                'page' => 1,
                'providers' => $meta['providers'],
                'categories' => $meta['categories'],
            ];
        } else {
            $result = $pickerService->browse([
                'query' => $query,
                'provider' => $provider,
                'category' => $category,
                'presets' => $presets,
                'restrictProviders' => $restrictProviders ?: null,
                'page' => $page,
                'perPage' => $perPage,
            ]);
        }

        $reply = $this->view('cv6\Core:Icon\PickerBrowse', '', $result);
        $reply->setJsonParams($result);
        return $reply;
    }

    public function actionAutoComplete(): AbstractReply
    {
        $this->assertRegistrationRequired();

        $q = trim($this->filter('q', 'str'));
        $providerId = $this->filter('provider', 'str');

        /** @var FrontendPickerService $pickerService */
        $pickerService = $this->service(FrontendPickerService::class);

        $browseResult = $pickerService->browse([
            'query' => $q,
            'provider' => $providerId !== '' ? $providerId : 'all',
            'page' => 1,
            'perPage' => 30,
        ]);

        $results = [];
        foreach ($browseResult['items'] as $item) {
            $results[] = [
                'id' => $item['value'],
                'text' => $item['label'],
                'icon' => $item['value'],
                'name' => $item['label'],
                'provider' => $item['provider'],
                'html' => $item['html'],
            ];
        }

        $viewParams = [
            'results' => $results,
        ];

        $reply = $this->view('cv6\Core:Icon\AutoComplete', '', $viewParams);
        $reply->setJsonParam('results', $results);
        return $reply;
    }

    public function actionPreviewIcon(): AbstractReply
    {
        $this->assertRegistrationRequired();

        $classes = $this->filter('classes', 'str');
        $providerId = $this->filter('provider', 'str');

        /** @var FrontendPickerService $pickerService */
        $pickerService = $this->service(FrontendPickerService::class);
        $validated = $pickerService->validateIcon(
            $classes,
            true,
            false,
            $providerId !== '' ? [$providerId] : null
        );

        $html = '';
        if ($validated !== null) {
            /** @var IconProviderRepo $providerRepo */
            $providerRepo = $this->repository(IconProviderRepo::class);
            $provider = $providerId !== ''
                ? $providerRepo->getFrontendProvider($providerId)
                : $providerRepo->getProviderForClasses($validated);

            if ($provider) {
                $html = $provider->render($validated, null, ['inline' => true]);
            }
        }

        $reply = $this->view('cv6\Core:Icon\Preview', '');
        $reply->setJsonParam('html', $html);
        $reply->setJsonParam('iconHtml', $html);
        return $reply;
    }

    /**
     * @return list<string>
     */
    protected function parseCsvParam(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn(string $v): bool => $v !== ''
        ));
    }
}
