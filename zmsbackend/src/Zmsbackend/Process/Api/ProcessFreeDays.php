<?php

namespace BO\Zmsbackend\Process\Api;

use BO\Mellon\Validator;
use BO\Slim\Render;
use BO\Zmsbackend\Api\BaseController;
use BO\Zmsbackend\Api\Response\Message;
use BO\Zmsbackend\Calendar\Exception\InvalidFirstDay;
use BO\Zmsbackend\Helper\User;
use BO\Zmsbackend\Process\Service\ProcessStatusFree;
use BO\Zmsentities\Calendar;

class ProcessFreeDays extends BaseController
{
    #[\Override]
    public function readResponse(
        \Psr\Http\Message\RequestInterface $request,
        \Psr\Http\Message\ResponseInterface $response,
        array $args
    ): \Psr\Http\Message\ResponseInterface {
        (new User($request))->checkAnyPermission('appointment', 'counter');

        $calendar = new Calendar(Validator::input()->isJson()->assertValid()->getValue());
        if (!$calendar->hasFirstAndLastDay()) {
            throw new InvalidFirstDay('First and last day are required');
        }

        $firstDay = $calendar->getFirstDay();
        $lastDay = $calendar->getLastDay()->setTime(0, 0);

        if ($lastDay < $firstDay || $lastDay > $firstDay->modify('+41 days')) {
            throw new InvalidFirstDay('The date range must contain between 1 and 42 days');
        }

        $slotsRequired = (int) Validator::param('slotsRequired')->isNumber()->getValue();
        $includeFullDays = 1 === (int) Validator::param('includeFullDays')->isNumber()->getValue();
        $calendar->days = (new ProcessStatusFree())->readFreeDates(
            $calendar,
            \App::getNow(),
            $slotsRequired,
            $includeFullDays
        );

        $message = Message::create($request);
        $message->data = [$calendar];
        return Render::withJson($response, $message->setUpdatedMetaData());
    }
}
