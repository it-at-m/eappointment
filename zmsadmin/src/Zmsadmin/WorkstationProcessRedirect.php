<?php

/**
 * @package Zmsadmin
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 **/

namespace BO\Zmsadmin;

use BO\Slim\Render;
use BO\Zmsentities\Helper\ProcessPlainText;
use Psr\Http\Message\RequestInterface;

class WorkstationProcessRedirect extends BaseController
{
    /**
     * @SuppressWarnings(Param)
     * @return \Psr\Http\Message\ResponseInterface
     */
    #[\Override]
    public function readResponse(
        RequestInterface $request,
        \Psr\Http\Message\ResponseInterface $response,
        array $args
    ): \Psr\Http\Message\ResponseInterface {
        $workstation = \App::$http->readGetResult('/workstation/', ['resolveReferences' => 2])->getEntity();
        $department = \App::$http
            ->readGetResult(
                '/scope/' . $workstation->scope['id'] . '/department/',
                ['resolveReferences' => 2]
            )->getEntity();
        $input = $request->getParsedBody();

        if ($request->getMethod() === 'POST') {
            if (empty($workstation->process) || !$workstation->process->hasId()) {
                return Render::redirect('workstation', [], []);
            }

            $validator = $request->getAttribute('validator');
            $selectedLocation = $validator->getParameter('location')->isNumber()->getValue();

            if (empty($selectedLocation)) {
                return Render::redirect(
                    'workstationProcessRedirect',
                    [],
                    [
                        'errors' => [
                            'location' => 'Bitte wählen Sie einen Standort aus.'
                        ]
                    ]
                );
            }

            $scope = \App::$http
                ->readGetResult(
                    '/scope/' . $selectedLocation . '/',
                    ['resolveReferences' => 2]
                )->getEntity();

            $newProcess = clone $workstation->process;
            $newProcess->scope = $scope;
            $newProcess->appointments[0]->scope = $scope;
            $newProcess->amendment = ProcessPlainText::normalize($input['amendment'] ?? '');

            \App::$http->readPostResult('/process/status/redirect/', $newProcess)->getEntity();

            return Render::redirect(
                $workstation->getVariantName(),
                [],
                getenv('ZMS_MATOMO_ENABLED') === 'true'
                    ? ['matomoEvent' => 'redirect_appointment']
                    : []
            );
        }

        return Render::withHtml(
            $response,
            'page/workstationProcessRedirect.twig',
            array(
                'title' => 'Kundendaten',
                'workstation' => $workstation,
                'department' => $department,
                'scope' => $workstation->scope,
                'scopes' => $department->getScopeList(),
                'menuActive' => 'workstation',
                'errors' => $request->getParam('errors') ?? null
            )
        );
    }
}
