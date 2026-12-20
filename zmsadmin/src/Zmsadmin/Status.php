<?php

/**
 *
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 *
 */

namespace BO\Zmsadmin;

use BO\Zmsentities\Exception\UserAccountMissingLogin;
use BO\Zmsentities\Workstation;

/**
 * Handle requests concerning services
 */
class Status extends BaseController
{
    private const array MISSING_LOGIN_TEMPLATES = [
        'BO\\Zmsentities\\Exception\\UserAccountMissingLogin',
        'BO\\Zmsbackend\\Workstation\\Exception\\WorkstationNotFound',
    ];

    /**
     * @SuppressWarnings(UnusedFormalParameter)
     * @return \Psr\Http\Message\ResponseInterface
     */
    #[\Override]
    public function readResponse(
        \Psr\Http\Message\RequestInterface $request,
        \Psr\Http\Message\ResponseInterface $response,
        array $args
    ): \Psr\Http\Message\ResponseInterface {
        try {
            $workstation = \App::$http->readGetResult('/workstation/')->getEntity();
        } catch (\BO\Zmsclient\Exception $exception) {
            if (in_array($exception->template, self::MISSING_LOGIN_TEMPLATES, true)) {
                throw new UserAccountMissingLogin();
            }
            throw $exception;
        }

        if (!$workstation instanceof Workstation) {
            throw new UserAccountMissingLogin();
        }

        $result = \App::$http->readGetResult('/status/');
        $isSuperuser = $workstation->getUseraccount()->isSuperUser();
        return \BO\Slim\Render::withHtml(
            $response,
            'page/status.twig',
            array(
                'title' => 'Status der Terminvereinbarung',
                'status' => $result->getEntity(),
                'workstation' => $workstation,
                'isSuperuser' => $isSuperuser,
                'phpVersion' => $isSuperuser ? PHP_VERSION : null,
                'nodeVersion' => $isSuperuser ? $this->readNodeVersion() : null,
            )
        );
    }

    private function readNodeVersion(): string
    {
        $stamp = dirname(__DIR__, 2) . '/NODE_VERSION';
        if (is_readable($stamp)) {
            $version = trim((string) file_get_contents($stamp));
            if (preg_match('/^v\d+\.\d+\.\d+/', $version) === 1) {
                return $version;
            }
        }

        $output = [];
        $exitCode = 1;
        exec('node --version 2>/dev/null', $output, $exitCode);
        $runtimeVersion = trim((string) ($output[0] ?? ''));
        if ($exitCode === 0 && preg_match('/^v\d+\.\d+\.\d+/', $runtimeVersion) === 1) {
            return $runtimeVersion;
        }

        return 'unbekannt';
    }
}
