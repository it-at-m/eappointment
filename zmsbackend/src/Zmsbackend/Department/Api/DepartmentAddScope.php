<?php

/**
 * @package ZMS API
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 **/

namespace BO\Zmsbackend\Department\Api;

use BO\Slim\Render;
use BO\Mellon\Validator;
use BO\Zmsbackend\Scope\Service\Scope as Query;

class DepartmentAddScope extends \BO\Zmsbackend\Api\BaseController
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
        $user = new \BO\Zmsbackend\Helper\User($request, 2);
        $user->checkPermissions('scope');
        $department = (new \BO\Zmsbackend\Department\Service\Department())->readEntity($args['id'], 1);
        $user->checkPermissions(
            'department',
            new \BO\Zmsentities\Useraccount\EntityAccess($department)
        );
        \BO\Zmsbackend\Helper\User::checkDepartment($args['id']);
        $input = Validator::input()->isJson()->assertValid()->getValue();
        $scope = new \BO\Zmsentities\Scope($input);
        $scope->testValid();
        $useraccount = \BO\Zmsbackend\Helper\User::readWorkstation()->getUseraccount();
        $isTechnicalAdmin = $useraccount->isSuperUser() || $useraccount->hasRole('system_admin');
        $horizonWasSubmitted = array_key_exists(
            'bookingHorizonDays',
            $input['preferences']['appointment'] ?? []
        );
        $requestedHorizon = $input['preferences']['appointment']['bookingHorizonDays']
            ?? \BO\Zmsentities\Scope::DEFAULT_BOOKING_HORIZON_DAYS;
        $horizon = filter_var($requestedHorizon, FILTER_VALIDATE_INT);
        if (
            $horizonWasSubmitted
            && $horizon !== \BO\Zmsentities\Scope::DEFAULT_BOOKING_HORIZON_DAYS
            && !$isTechnicalAdmin
        ) {
            throw new \BO\Zmsentities\Exception\UserAccountMissingRights(
                'Only technical administrators may change the booking horizon'
            );
        }
        $scope->preferences['appointment']['bookingHorizonDays'] ??=
            \BO\Zmsentities\Scope::DEFAULT_BOOKING_HORIZON_DAYS;
        $scope->assertValidBookingHorizon();
        $scope->assertValidBookableDefault();

        $message = \BO\Zmsbackend\Api\Response\Message::create($request);
        $message->data = (new Query())->writeEntity($scope, $args['id']);

        $response = Render::withLastModified($response, time(), '0');
        $response = Render::withJson($response, $message->setUpdatedMetaData(), $message->getStatuscode());
        return $response;
    }
}
