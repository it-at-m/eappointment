<?php

/**
 *
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 *
 */

namespace BO\Zmsstatistic;

use BO\Slim\Render;
use BO\Zmsentities\Exception\UserAccountMissingLogin;
use BO\Zmsentities\Workstation;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Handle requests concerning services
 */
class Status extends BaseController
{
    protected bool $withAccess = false;

    private const array MISSING_LOGIN_TEMPLATES = [
        'BO\\Zmsentities\\Exception\\UserAccountMissingLogin',
        'BO\\Zmsbackend\\Workstation\\Exception\\WorkstationNotFound',
    ];

    /**
     * @SuppressWarnings(UnusedFormalParameter)
     * @return ResponseInterface
     */
    #[\Override]
    public function readResponse(
        RequestInterface $request,
        ResponseInterface $response,
        array $args
    ): mixed {
        try {
            $workstation = \App::http()->readGetResult('/workstation/')->getEntity();
        } catch (\BO\Zmsclient\Exception $exception) {
            if (in_array($exception->template, self::MISSING_LOGIN_TEMPLATES, true)) {
                throw new UserAccountMissingLogin();
            }
            throw $exception;
        }

        if (!$workstation instanceof Workstation) {
            throw new UserAccountMissingLogin();
        }

        $result = \App::http()->readGetResult('/status/');
        $isSuperuser = $workstation->getUseraccount()->isSuperUser();
        return Render::withHtml(
            $response,
            'page/status.twig',
            array(
                'title' => 'Status der Terminvereinbarung',
                'workstation' => $workstation,
                'status' => $result->getEntity(),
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
