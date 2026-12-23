<?php

declare(strict_types=1);

namespace cv6\Core\Admin\Controller;

use cv6\Core\Service\Gemini\Client as GeminiClient;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;
use XF\Mvc\Reply\AbstractReply;

class Gemini extends AbstractController
{
    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('option');
    }

    public function actionIndex(): AbstractReply
    {
        return $this->redirect($this->buildLink('options/groups', ['group_id' => 'cv6Gemini']));
    }

    public function actionTest(): AbstractReply
    {
        $this->assertPostOnly();
        $this->setResponseType('json');

        $apiKeyInput = trim($this->filter('api_key', 'str'));
        $modelInput = trim($this->filter('model', 'str'));
        $apiVersionInput = trim($this->filter('api_version', 'str'));

        /** @var GeminiClient $client */
        $client = $this->service(GeminiClient::class);
        $useInputKey = ($client->getConfigSource() !== 'config' && $apiKeyInput !== '') ? $apiKeyInput : null;
        $result = $client->testConnection(
            $useInputKey,
            $modelInput !== '' ? $modelInput : null,
            $apiVersionInput !== '' ? $apiVersionInput : null
        );

        if ($result['ok']) {
            $message = \XF::phrase('cv6_core_gemini_test_success', [
                'model' => $result['model'],
                'version' => $result['api_version'],
                'latency' => $result['latency_ms'],
            ])->render('raw');
        } elseif ($result['error_code'] === 'missing_key') {
            $message = \XF::phrase('cv6_core_gemini_test_missing_key')->render('raw');
        } elseif ($result['error_code'] === 'network_error') {
            $message = \XF::phrase('cv6_core_gemini_test_network_error', [
                'error' => $result['error'],
            ])->render('raw');
        } elseif ($result['error_code'] === 'invalid_model') {
            $message = \XF::phrase('cv6_core_gemini_invalid_model')->render('raw');
        } else {
            $message = \XF::phrase('cv6_core_gemini_test_failed', [
                'status' => $result['status'],
                'error' => $result['error'],
            ])->render('raw');
        }

        $viewParams = [
            'ok' => $result['ok'],
            'status' => $result['status'],
            'model' => $result['model'],
            'apiVersion' => $result['api_version'],
            'source' => $result['source'],
            'latencyMs' => $result['latency_ms'],
            'reply' => $result['reply'],
            'message' => $message,
        ];

        $reply = $this->view('cv6\Core:Gemini\Test', '', $viewParams);
        $reply->setJsonParams($viewParams);
        return $reply;
    }
}
