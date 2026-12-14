<?php

/**
 * @package ZMS API
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 **/

namespace BO\Zmsbackend\Scope\Api;

use BO\Slim\Render;
use BO\Mellon\Validator;
use BO\Zmsbackend\Scope\Service\Scope;

class ScopeUpdate extends \BO\Zmsbackend\Api\BaseController
{
    /**
     * @SuppressWarnings(Param)
     * @return \Psr\Http\Message\ResponseInterface
     */
    #[\Override]
    public function readResponse(
        \Psr\Http\Message\RequestInterface $request,
        \Psr\Http\Message\ResponseInterface $response,
        array $args
    ) {
        $input = Validator::input()->isJson()->assertValid()->getValue();
        $existingScope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity($args['id'], 1);
        if (! $existingScope) {
            throw new \BO\Zmsbackend\Scope\Exception\ScopeNotFound();
        }
        $scope = clone $existingScope;
        $scope->addData($input);
        $scope->id = $existingScope->id;
        $scope->testValid('de_DE', 1);

        $user = new \BO\Zmsbackend\Helper\User($request, 2);
        $user->checkAnyPermission(
            'restrictedscope',
            'scope'
        );
        $user->checkPermissions(
            new \BO\Zmsentities\Useraccount\EntityAccess($existingScope)
        );

        $useraccount = \BO\Zmsbackend\Helper\User::readWorkstation()->getUseraccount();
        $isTechnicalAdmin = $useraccount->isSuperUser() || $useraccount->hasRole('system_admin');
        $incomingAppointmentPreferences = $input['preferences']['appointment'] ?? [];
        $horizonWasSubmitted = array_key_exists('bookingHorizonDays', $incomingAppointmentPreferences);
        $requestedHorizon = $incomingAppointmentPreferences['bookingHorizonDays'] ?? null;
        $horizonChanged = $horizonWasSubmitted
            && filter_var($requestedHorizon, FILTER_VALIDATE_INT) !== $existingScope->getBookingHorizonDays();
        if ($horizonWasSubmitted && $horizonChanged && !$isTechnicalAdmin) {
            throw new \BO\Zmsentities\Exception\UserAccountMissingRights(
                'Only technical administrators may change the booking horizon'
            );
        }

        if ($horizonChanged) {
            $scope->assertValidBookingHorizon();
        }
        $bookableDefaultsChanged =
            (string) $existingScope->getPreference('appointment', 'startInDaysDefault', false, 1)
                !== (string) $scope->getPreference('appointment', 'startInDaysDefault', false, 1)
            || (string) $existingScope->getPreference('appointment', 'endInDaysDefault', false, 60)
                !== (string) $scope->getPreference('appointment', 'endInDaysDefault', false, 60);
        if ($horizonChanged || $bookableDefaultsChanged) {
            $scope->assertValidBookableDefault();
        }
        if (! \BO\Zmsbackend\Helper\User::readWorkstation()->getUseraccount()->hasPermissions(['scope'])) {
            $scope = $scope->withProviderSourceFrom($existingScope);
        }

        $message = \BO\Zmsbackend\Api\Response\Message::create($request);
        $message->data = (new \BO\Zmsbackend\Scope\Service\Scope())->updateEntity($scope->id, $scope);

        $response = Render::withLastModified($response, time(), '0');
        $response = Render::withJson($response, $message, $message->getStatuscode());
        return $response;
    }
}
