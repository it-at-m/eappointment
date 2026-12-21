<?php

/**
 * @package ZMS API
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 **/

namespace BO\Zmsbackend\Availability\Api;

use BO\Mellon\Validator;
use BO\Slim\Render;
use BO\Zmsbackend\Api\Response\Message;
use BO\Zmsbackend\Availability\Exception\AvailabilityListUpdateFailed;
use BO\Zmsbackend\Availability\Service\Availability;
use BO\Zmsbackend\Exception\BadRequest;
use BO\Zmsbackend\Helper\User;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class AvailabilityListUpdate extends \BO\Zmsbackend\Api\BaseController
{
    /**
     * @SuppressWarnings(Param)
     */
    #[\Override]
    public function readResponse(
        RequestInterface $request,
        ResponseInterface $response,
        array $args
    ): ResponseInterface {
        (new User($request))->checkPermissions('availability');
        $input = Validator::input()->isJson()->assertValid()->getValue();
        $resolveReferences = Validator::param('resolveReferences')->isNumber()->setDefault(2)->getValue();
        if (!$input) {
            throw new BadRequest('No input data provided');
        }
        $availabilityList = $input['availabilityList'] ?? null;
        if (!is_array($availabilityList) || !$availabilityList) {
            throw new BadRequest('Invalid availabilityList');
        }
        $date = $input['selectedDate'] ?? null;
        $selectedDate = is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (!$selectedDate || $selectedDate->format('Y-m-d') !== $date) {
            throw new BadRequest('Invalid selectedDate');
        }

        [$updated, $errors] = (new Availability())->updateList($availabilityList, $selectedDate, $resolveReferences);
        $message = Message::create($request);
        $message->data = $updated->getArrayCopy();
        if ($errors) {
            $message->meta->error = true;
            $message->meta->message = json_encode(['errors' => $errors]);
            $message->meta->exception = AvailabilityListUpdateFailed::class;
            return Render::withJson($response, $message, 400);
        }

        $response = Render::withLastModified($response, time(), '0');
        return Render::withJson($response, $message->setUpdatedMetaData(), $message->getStatuscode());
    }
}
