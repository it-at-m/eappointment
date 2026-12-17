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
        $service = new Scope();
        $existingScope = $service->readEntity($args['id']);
        if (! $existingScope) {
            throw new \BO\Zmsbackend\Scope\Exception\ScopeNotFound();
        }
        $user = new \BO\Zmsbackend\Helper\User($request, 2);
        $user->checkAnyPermission(
            'restrictedscope',
            'scope'
        );
        $user->checkPermissions(
            new \BO\Zmsentities\Useraccount\EntityAccess($existingScope)
        );

        $useraccount = \BO\Zmsbackend\Helper\User::readWorkstation()->getUseraccount();
        $message = \BO\Zmsbackend\Api\Response\Message::create($request);
        $message->data = $service->updateFromInput($existingScope->id, $input, $useraccount);

        $response = Render::withLastModified($response, time(), '0');
        $response = Render::withJson($response, $message, $message->getStatuscode());
        return $response;
    }
}
