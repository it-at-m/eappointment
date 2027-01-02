<?php

namespace BO\Zmsadmin;

use BO\Slim\Render;
use BO\Zmsadmin\Helper\AppointmentFormHelper;
use BO\Zmsadmin\Helper\ClusterHelper;
use BO\Zmsadmin\Helper\GraphDefaults;
use BO\Zmsentities\Calendar;
use BO\Zmsentities\Day;

class AppointmentFormAvailableDays extends BaseController
{
    #[\Override]
    public function readResponse(
        \Psr\Http\Message\RequestInterface $request,
        \Psr\Http\Message\ResponseInterface $response,
        array $args
    ): \Psr\Http\Message\ResponseInterface {
        $workstation = \App::$http->readGetResult('/workstation/', [
            'resolveReferences' => 2,
            'gql' => GraphDefaults::getWorkstation(),
        ])->getEntity();
        $workstation->getUseraccount()->testAnyPermission(['appointment', 'counter']);

        $validator = $request->getAttribute('validator');
        $month = $validator->getParameter('month')->isString()->getValue();
        $firstDay = $this->parseMonthStart($month);
        if ($firstDay === null) {
            return Render::withJson($response, ['error' => 'Invalid month'], 400);
        }

        $firstVisibleDay = $firstDay->modify('monday this week');
        $lastVisibleDay = $firstDay->modify('last day of this month')->modify('sunday this week');
        $availability = [
            'startDate' => $firstVisibleDay->format('Y-m-d'),
            'endDate' => $lastVisibleDay->format('Y-m-d'),
            'availableDates' => [],
            'fullDates' => [],
        ];

        if ($availability['endDate'] < \App::$now->format('Y-m-d')) {
            return Render::withJson($response, $availability);
        }

        $process = AppointmentFormHelper::readSelectedProcess($request);
        $scope = AppointmentFormHelper::readSelectedScope($request, $workstation, $process);
        if (!$scope || !$scope->hasId()) {
            return Render::withJson($response, $availability);
        }
        if (!$workstation->hasSuperUseraccount()) {
            $allowedScopes = (new ClusterHelper($workstation))->getScopeList();
            if ($process) {
                $workstation->validateProcessScopeAccess($allowedScopes, $process);
            }
            if (!$allowedScopes->hasEntity($scope->getId())) {
                return Render::withJson($response, ['error' => 'Invalid scope'], 403);
            }
        }

        $calendar = (new Calendar())
            ->addScope((string) $scope->getId())
            ->setFirstDayTime($firstVisibleDay)
            ->setLastDayTime($lastVisibleDay);
        $slotsRequired = (int) AppointmentFormHelper::setSlotsRequired($validator, $scope, $process);
        $availability = array_replace($availability, $this->readDateStatuses($calendar, $slotsRequired));

        return Render::withJson($response, $availability);
    }

    /** @return array{availableDates: list<string>, fullDates: list<string>} */
    private function readDateStatuses(Calendar $calendar, int $slotsRequired): array
    {
        $result = \App::$http->readPostResult('/process/status/free/days/', $calendar, [
            'slotsRequired' => $slotsRequired,
            'includeFullDays' => 1,
        ])->getEntity();

        $datesByStatus = [Day::BOOKABLE => [], Day::FULL => []];
        foreach ($result->getDayList() as $day) {
            $datesByStatus[$day->status][] = $day->toDateTime()->format('Y-m-d');
        }

        return [
            'availableDates' => $datesByStatus[Day::BOOKABLE],
            'fullDates' => $datesByStatus[Day::FULL],
        ];
    }

    private function parseMonthStart(mixed $month): ?\DateTimeImmutable
    {
        if (!is_string($month) || !preg_match('/^[0-9]{4}-[0-9]{2}$/D', $month)) {
            return null;
        }

        $firstDay = \DateTimeImmutable::createFromFormat('!Y-m', $month, \App::$now->getTimezone());
        if ($firstDay === false || $firstDay->format('Y-m') !== $month) {
            return null;
        }

        return $firstDay;
    }
}
