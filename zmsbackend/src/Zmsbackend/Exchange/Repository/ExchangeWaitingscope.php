<?php

namespace BO\Zmsbackend\Exchange\Repository;

class ExchangeWaitingscope extends \BO\Zmsbackend\Query\Base
{
    /**
     * @var String TABLE mysql table reference
     */
    const string TABLE = 'wartenrstatistik';

    const string WAITING_VALUES = "
        SUM(hour_00_waiting_time_spontaneous * hour_00_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_00_waiting_time_spontaneous IS NOT NULL THEN hour_00_waiting_count_spontaneous END), 0)
            as hour_00_waiting_time_spontaneous,
        SUM(hour_01_waiting_time_spontaneous * hour_01_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_01_waiting_time_spontaneous IS NOT NULL THEN hour_01_waiting_count_spontaneous END), 0)
            as hour_01_waiting_time_spontaneous,
        SUM(hour_02_waiting_time_spontaneous * hour_02_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_02_waiting_time_spontaneous IS NOT NULL THEN hour_02_waiting_count_spontaneous END), 0)
            as hour_02_waiting_time_spontaneous,
        SUM(hour_03_waiting_time_spontaneous * hour_03_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_03_waiting_time_spontaneous IS NOT NULL THEN hour_03_waiting_count_spontaneous END), 0)
            as hour_03_waiting_time_spontaneous,
        SUM(hour_04_waiting_time_spontaneous * hour_04_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_04_waiting_time_spontaneous IS NOT NULL THEN hour_04_waiting_count_spontaneous END), 0)
            as hour_04_waiting_time_spontaneous,
        SUM(hour_05_waiting_time_spontaneous * hour_05_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_05_waiting_time_spontaneous IS NOT NULL THEN hour_05_waiting_count_spontaneous END), 0)
            as hour_05_waiting_time_spontaneous,
        SUM(hour_06_waiting_time_spontaneous * hour_06_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_06_waiting_time_spontaneous IS NOT NULL THEN hour_06_waiting_count_spontaneous END), 0)
            as hour_06_waiting_time_spontaneous,
        SUM(hour_07_waiting_time_spontaneous * hour_07_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_07_waiting_time_spontaneous IS NOT NULL THEN hour_07_waiting_count_spontaneous END), 0)
            as hour_07_waiting_time_spontaneous,
        SUM(hour_08_waiting_time_spontaneous * hour_08_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_08_waiting_time_spontaneous IS NOT NULL THEN hour_08_waiting_count_spontaneous END), 0)
            as hour_08_waiting_time_spontaneous,
        SUM(hour_09_waiting_time_spontaneous * hour_09_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_09_waiting_time_spontaneous IS NOT NULL THEN hour_09_waiting_count_spontaneous END), 0)
            as hour_09_waiting_time_spontaneous,
        SUM(hour_10_waiting_time_spontaneous * hour_10_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_10_waiting_time_spontaneous IS NOT NULL THEN hour_10_waiting_count_spontaneous END), 0)
            as hour_10_waiting_time_spontaneous,
        SUM(hour_11_waiting_time_spontaneous * hour_11_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_11_waiting_time_spontaneous IS NOT NULL THEN hour_11_waiting_count_spontaneous END), 0)
            as hour_11_waiting_time_spontaneous,
        SUM(hour_12_waiting_time_spontaneous * hour_12_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_12_waiting_time_spontaneous IS NOT NULL THEN hour_12_waiting_count_spontaneous END), 0)
            as hour_12_waiting_time_spontaneous,
        SUM(hour_13_waiting_time_spontaneous * hour_13_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_13_waiting_time_spontaneous IS NOT NULL THEN hour_13_waiting_count_spontaneous END), 0)
            as hour_13_waiting_time_spontaneous,
        SUM(hour_14_waiting_time_spontaneous * hour_14_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_14_waiting_time_spontaneous IS NOT NULL THEN hour_14_waiting_count_spontaneous END), 0)
            as hour_14_waiting_time_spontaneous,
        SUM(hour_15_waiting_time_spontaneous * hour_15_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_15_waiting_time_spontaneous IS NOT NULL THEN hour_15_waiting_count_spontaneous END), 0)
            as hour_15_waiting_time_spontaneous,
        SUM(hour_16_waiting_time_spontaneous * hour_16_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_16_waiting_time_spontaneous IS NOT NULL THEN hour_16_waiting_count_spontaneous END), 0)
            as hour_16_waiting_time_spontaneous,
        SUM(hour_17_waiting_time_spontaneous * hour_17_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_17_waiting_time_spontaneous IS NOT NULL THEN hour_17_waiting_count_spontaneous END), 0)
            as hour_17_waiting_time_spontaneous,
        SUM(hour_18_waiting_time_spontaneous * hour_18_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_18_waiting_time_spontaneous IS NOT NULL THEN hour_18_waiting_count_spontaneous END), 0)
            as hour_18_waiting_time_spontaneous,
        SUM(hour_19_waiting_time_spontaneous * hour_19_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_19_waiting_time_spontaneous IS NOT NULL THEN hour_19_waiting_count_spontaneous END), 0)
            as hour_19_waiting_time_spontaneous,
        SUM(hour_20_waiting_time_spontaneous * hour_20_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_20_waiting_time_spontaneous IS NOT NULL THEN hour_20_waiting_count_spontaneous END), 0)
            as hour_20_waiting_time_spontaneous,
        SUM(hour_21_waiting_time_spontaneous * hour_21_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_21_waiting_time_spontaneous IS NOT NULL THEN hour_21_waiting_count_spontaneous END), 0)
            as hour_21_waiting_time_spontaneous,
        SUM(hour_22_waiting_time_spontaneous * hour_22_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_22_waiting_time_spontaneous IS NOT NULL THEN hour_22_waiting_count_spontaneous END), 0)
            as hour_22_waiting_time_spontaneous,
        SUM(hour_23_waiting_time_spontaneous * hour_23_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_23_waiting_time_spontaneous IS NOT NULL THEN hour_23_waiting_count_spontaneous END), 0)
            as hour_23_waiting_time_spontaneous,
        SUM(hour_00_estimated_waiting_time_spontaneous * hour_00_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_00_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_00_waiting_count_spontaneous END), 0)
            as hour_00_estimated_waiting_time_spontaneous,
        SUM(hour_01_estimated_waiting_time_spontaneous * hour_01_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_01_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_01_waiting_count_spontaneous END), 0)
            as hour_01_estimated_waiting_time_spontaneous,
        SUM(hour_02_estimated_waiting_time_spontaneous * hour_02_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_02_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_02_waiting_count_spontaneous END), 0)
            as hour_02_estimated_waiting_time_spontaneous,
        SUM(hour_03_estimated_waiting_time_spontaneous * hour_03_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_03_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_03_waiting_count_spontaneous END), 0)
            as hour_03_estimated_waiting_time_spontaneous,
        SUM(hour_04_estimated_waiting_time_spontaneous * hour_04_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_04_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_04_waiting_count_spontaneous END), 0)
            as hour_04_estimated_waiting_time_spontaneous,
        SUM(hour_05_estimated_waiting_time_spontaneous * hour_05_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_05_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_05_waiting_count_spontaneous END), 0)
            as hour_05_estimated_waiting_time_spontaneous,
        SUM(hour_06_estimated_waiting_time_spontaneous * hour_06_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_06_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_06_waiting_count_spontaneous END), 0)
            as hour_06_estimated_waiting_time_spontaneous,
        SUM(hour_07_estimated_waiting_time_spontaneous * hour_07_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_07_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_07_waiting_count_spontaneous END), 0)
            as hour_07_estimated_waiting_time_spontaneous,
        SUM(hour_08_estimated_waiting_time_spontaneous * hour_08_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_08_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_08_waiting_count_spontaneous END), 0)
            as hour_08_estimated_waiting_time_spontaneous,
        SUM(hour_09_estimated_waiting_time_spontaneous * hour_09_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_09_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_09_waiting_count_spontaneous END), 0)
            as hour_09_estimated_waiting_time_spontaneous,
        SUM(hour_10_estimated_waiting_time_spontaneous * hour_10_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_10_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_10_waiting_count_spontaneous END), 0)
            as hour_10_estimated_waiting_time_spontaneous,
        SUM(hour_11_estimated_waiting_time_spontaneous * hour_11_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_11_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_11_waiting_count_spontaneous END), 0)
            as hour_11_estimated_waiting_time_spontaneous,
        SUM(hour_12_estimated_waiting_time_spontaneous * hour_12_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_12_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_12_waiting_count_spontaneous END), 0)
            as hour_12_estimated_waiting_time_spontaneous,
        SUM(hour_13_estimated_waiting_time_spontaneous * hour_13_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_13_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_13_waiting_count_spontaneous END), 0)
            as hour_13_estimated_waiting_time_spontaneous,
        SUM(hour_14_estimated_waiting_time_spontaneous * hour_14_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_14_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_14_waiting_count_spontaneous END), 0)
            as hour_14_estimated_waiting_time_spontaneous,
        SUM(hour_15_estimated_waiting_time_spontaneous * hour_15_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_15_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_15_waiting_count_spontaneous END), 0)
            as hour_15_estimated_waiting_time_spontaneous,
        SUM(hour_16_estimated_waiting_time_spontaneous * hour_16_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_16_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_16_waiting_count_spontaneous END), 0)
            as hour_16_estimated_waiting_time_spontaneous,
        SUM(hour_17_estimated_waiting_time_spontaneous * hour_17_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_17_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_17_waiting_count_spontaneous END), 0)
            as hour_17_estimated_waiting_time_spontaneous,
        SUM(hour_18_estimated_waiting_time_spontaneous * hour_18_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_18_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_18_waiting_count_spontaneous END), 0)
            as hour_18_estimated_waiting_time_spontaneous,
        SUM(hour_19_estimated_waiting_time_spontaneous * hour_19_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_19_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_19_waiting_count_spontaneous END), 0)
            as hour_19_estimated_waiting_time_spontaneous,
        SUM(hour_20_estimated_waiting_time_spontaneous * hour_20_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_20_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_20_waiting_count_spontaneous END), 0)
            as hour_20_estimated_waiting_time_spontaneous,
        SUM(hour_21_estimated_waiting_time_spontaneous * hour_21_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_21_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_21_waiting_count_spontaneous END), 0)
            as hour_21_estimated_waiting_time_spontaneous,
        SUM(hour_22_estimated_waiting_time_spontaneous * hour_22_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_22_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_22_waiting_count_spontaneous END), 0)
            as hour_22_estimated_waiting_time_spontaneous,
        SUM(hour_23_estimated_waiting_time_spontaneous * hour_23_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_23_estimated_waiting_time_spontaneous IS NOT NULL THEN hour_23_waiting_count_spontaneous END), 0)
            as hour_23_estimated_waiting_time_spontaneous,
        SUM(hour_00_way_time_spontaneous * hour_00_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_00_way_time_spontaneous IS NOT NULL THEN hour_00_waiting_count_spontaneous END), 0)
            as hour_00_way_time_spontaneous,
        SUM(hour_01_way_time_spontaneous * hour_01_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_01_way_time_spontaneous IS NOT NULL THEN hour_01_waiting_count_spontaneous END), 0)
            as hour_01_way_time_spontaneous,
        SUM(hour_02_way_time_spontaneous * hour_02_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_02_way_time_spontaneous IS NOT NULL THEN hour_02_waiting_count_spontaneous END), 0)
            as hour_02_way_time_spontaneous,
        SUM(hour_03_way_time_spontaneous * hour_03_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_03_way_time_spontaneous IS NOT NULL THEN hour_03_waiting_count_spontaneous END), 0)
            as hour_03_way_time_spontaneous,
        SUM(hour_04_way_time_spontaneous * hour_04_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_04_way_time_spontaneous IS NOT NULL THEN hour_04_waiting_count_spontaneous END), 0)
            as hour_04_way_time_spontaneous,
        SUM(hour_05_way_time_spontaneous * hour_05_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_05_way_time_spontaneous IS NOT NULL THEN hour_05_waiting_count_spontaneous END), 0)
            as hour_05_way_time_spontaneous,
        SUM(hour_06_way_time_spontaneous * hour_06_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_06_way_time_spontaneous IS NOT NULL THEN hour_06_waiting_count_spontaneous END), 0)
            as hour_06_way_time_spontaneous,
        SUM(hour_07_way_time_spontaneous * hour_07_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_07_way_time_spontaneous IS NOT NULL THEN hour_07_waiting_count_spontaneous END), 0)
            as hour_07_way_time_spontaneous,
        SUM(hour_08_way_time_spontaneous * hour_08_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_08_way_time_spontaneous IS NOT NULL THEN hour_08_waiting_count_spontaneous END), 0)
            as hour_08_way_time_spontaneous,
        SUM(hour_09_way_time_spontaneous * hour_09_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_09_way_time_spontaneous IS NOT NULL THEN hour_09_waiting_count_spontaneous END), 0)
            as hour_09_way_time_spontaneous,
        SUM(hour_10_way_time_spontaneous * hour_10_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_10_way_time_spontaneous IS NOT NULL THEN hour_10_waiting_count_spontaneous END), 0)
            as hour_10_way_time_spontaneous,
        SUM(hour_11_way_time_spontaneous * hour_11_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_11_way_time_spontaneous IS NOT NULL THEN hour_11_waiting_count_spontaneous END), 0)
            as hour_11_way_time_spontaneous,
        SUM(hour_12_way_time_spontaneous * hour_12_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_12_way_time_spontaneous IS NOT NULL THEN hour_12_waiting_count_spontaneous END), 0)
            as hour_12_way_time_spontaneous,
        SUM(hour_13_way_time_spontaneous * hour_13_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_13_way_time_spontaneous IS NOT NULL THEN hour_13_waiting_count_spontaneous END), 0)
            as hour_13_way_time_spontaneous,
        SUM(hour_14_way_time_spontaneous * hour_14_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_14_way_time_spontaneous IS NOT NULL THEN hour_14_waiting_count_spontaneous END), 0)
            as hour_14_way_time_spontaneous,
        SUM(hour_15_way_time_spontaneous * hour_15_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_15_way_time_spontaneous IS NOT NULL THEN hour_15_waiting_count_spontaneous END), 0)
            as hour_15_way_time_spontaneous,
        SUM(hour_16_way_time_spontaneous * hour_16_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_16_way_time_spontaneous IS NOT NULL THEN hour_16_waiting_count_spontaneous END), 0)
            as hour_16_way_time_spontaneous,
        SUM(hour_17_way_time_spontaneous * hour_17_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_17_way_time_spontaneous IS NOT NULL THEN hour_17_waiting_count_spontaneous END), 0)
            as hour_17_way_time_spontaneous,
        SUM(hour_18_way_time_spontaneous * hour_18_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_18_way_time_spontaneous IS NOT NULL THEN hour_18_waiting_count_spontaneous END), 0)
            as hour_18_way_time_spontaneous,
        SUM(hour_19_way_time_spontaneous * hour_19_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_19_way_time_spontaneous IS NOT NULL THEN hour_19_waiting_count_spontaneous END), 0)
            as hour_19_way_time_spontaneous,
        SUM(hour_20_way_time_spontaneous * hour_20_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_20_way_time_spontaneous IS NOT NULL THEN hour_20_waiting_count_spontaneous END), 0)
            as hour_20_way_time_spontaneous,
        SUM(hour_21_way_time_spontaneous * hour_21_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_21_way_time_spontaneous IS NOT NULL THEN hour_21_waiting_count_spontaneous END), 0)
            as hour_21_way_time_spontaneous,
        SUM(hour_22_way_time_spontaneous * hour_22_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_22_way_time_spontaneous IS NOT NULL THEN hour_22_waiting_count_spontaneous END), 0)
            as hour_22_way_time_spontaneous,
        SUM(hour_23_way_time_spontaneous * hour_23_waiting_count_spontaneous)
            / NULLIF(SUM(CASE WHEN hour_23_way_time_spontaneous IS NOT NULL THEN hour_23_waiting_count_spontaneous END), 0)
            as hour_23_way_time_spontaneous,
        SUM(hour_00_waiting_count_spontaneous) as hour_00_waiting_count_spontaneous,
        SUM(hour_01_waiting_count_spontaneous) as hour_01_waiting_count_spontaneous,
        SUM(hour_02_waiting_count_spontaneous) as hour_02_waiting_count_spontaneous,
        SUM(hour_03_waiting_count_spontaneous) as hour_03_waiting_count_spontaneous,
        SUM(hour_04_waiting_count_spontaneous) as hour_04_waiting_count_spontaneous,
        SUM(hour_05_waiting_count_spontaneous) as hour_05_waiting_count_spontaneous,
        SUM(hour_06_waiting_count_spontaneous) as hour_06_waiting_count_spontaneous,
        SUM(hour_07_waiting_count_spontaneous) as hour_07_waiting_count_spontaneous,
        SUM(hour_08_waiting_count_spontaneous) as hour_08_waiting_count_spontaneous,
        SUM(hour_09_waiting_count_spontaneous) as hour_09_waiting_count_spontaneous,
        SUM(hour_10_waiting_count_spontaneous) as hour_10_waiting_count_spontaneous,
        SUM(hour_11_waiting_count_spontaneous) as hour_11_waiting_count_spontaneous,
        SUM(hour_12_waiting_count_spontaneous) as hour_12_waiting_count_spontaneous,
        SUM(hour_13_waiting_count_spontaneous) as hour_13_waiting_count_spontaneous,
        SUM(hour_14_waiting_count_spontaneous) as hour_14_waiting_count_spontaneous,
        SUM(hour_15_waiting_count_spontaneous) as hour_15_waiting_count_spontaneous,
        SUM(hour_16_waiting_count_spontaneous) as hour_16_waiting_count_spontaneous,
        SUM(hour_17_waiting_count_spontaneous) as hour_17_waiting_count_spontaneous,
        SUM(hour_18_waiting_count_spontaneous) as hour_18_waiting_count_spontaneous,
        SUM(hour_19_waiting_count_spontaneous) as hour_19_waiting_count_spontaneous,
        SUM(hour_20_waiting_count_spontaneous) as hour_20_waiting_count_spontaneous,
        SUM(hour_21_waiting_count_spontaneous) as hour_21_waiting_count_spontaneous,
        SUM(hour_22_waiting_count_spontaneous) as hour_22_waiting_count_spontaneous,
        SUM(hour_23_waiting_count_spontaneous) as hour_23_waiting_count_spontaneous,
        SUM(hour_00_waiting_time_appointment * hour_00_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_00_waiting_time_appointment IS NOT NULL THEN hour_00_waiting_count_appointment END), 0)
            as hour_00_waiting_time_appointment,
        SUM(hour_01_waiting_time_appointment * hour_01_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_01_waiting_time_appointment IS NOT NULL THEN hour_01_waiting_count_appointment END), 0)
            as hour_01_waiting_time_appointment,
        SUM(hour_02_waiting_time_appointment * hour_02_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_02_waiting_time_appointment IS NOT NULL THEN hour_02_waiting_count_appointment END), 0)
            as hour_02_waiting_time_appointment,
        SUM(hour_03_waiting_time_appointment * hour_03_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_03_waiting_time_appointment IS NOT NULL THEN hour_03_waiting_count_appointment END), 0)
            as hour_03_waiting_time_appointment,
        SUM(hour_04_waiting_time_appointment * hour_04_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_04_waiting_time_appointment IS NOT NULL THEN hour_04_waiting_count_appointment END), 0)
            as hour_04_waiting_time_appointment,
        SUM(hour_05_waiting_time_appointment * hour_05_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_05_waiting_time_appointment IS NOT NULL THEN hour_05_waiting_count_appointment END), 0)
            as hour_05_waiting_time_appointment,
        SUM(hour_06_waiting_time_appointment * hour_06_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_06_waiting_time_appointment IS NOT NULL THEN hour_06_waiting_count_appointment END), 0)
            as hour_06_waiting_time_appointment,
        SUM(hour_07_waiting_time_appointment * hour_07_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_07_waiting_time_appointment IS NOT NULL THEN hour_07_waiting_count_appointment END), 0)
            as hour_07_waiting_time_appointment,
        SUM(hour_08_waiting_time_appointment * hour_08_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_08_waiting_time_appointment IS NOT NULL THEN hour_08_waiting_count_appointment END), 0)
            as hour_08_waiting_time_appointment,
        SUM(hour_09_waiting_time_appointment * hour_09_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_09_waiting_time_appointment IS NOT NULL THEN hour_09_waiting_count_appointment END), 0)
            as hour_09_waiting_time_appointment,
        SUM(hour_10_waiting_time_appointment * hour_10_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_10_waiting_time_appointment IS NOT NULL THEN hour_10_waiting_count_appointment END), 0)
            as hour_10_waiting_time_appointment,
        SUM(hour_11_waiting_time_appointment * hour_11_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_11_waiting_time_appointment IS NOT NULL THEN hour_11_waiting_count_appointment END), 0)
            as hour_11_waiting_time_appointment,
        SUM(hour_12_waiting_time_appointment * hour_12_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_12_waiting_time_appointment IS NOT NULL THEN hour_12_waiting_count_appointment END), 0)
            as hour_12_waiting_time_appointment,
        SUM(hour_13_waiting_time_appointment * hour_13_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_13_waiting_time_appointment IS NOT NULL THEN hour_13_waiting_count_appointment END), 0)
            as hour_13_waiting_time_appointment,
        SUM(hour_14_waiting_time_appointment * hour_14_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_14_waiting_time_appointment IS NOT NULL THEN hour_14_waiting_count_appointment END), 0)
            as hour_14_waiting_time_appointment,
        SUM(hour_15_waiting_time_appointment * hour_15_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_15_waiting_time_appointment IS NOT NULL THEN hour_15_waiting_count_appointment END), 0)
            as hour_15_waiting_time_appointment,
        SUM(hour_16_waiting_time_appointment * hour_16_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_16_waiting_time_appointment IS NOT NULL THEN hour_16_waiting_count_appointment END), 0)
            as hour_16_waiting_time_appointment,
        SUM(hour_17_waiting_time_appointment * hour_17_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_17_waiting_time_appointment IS NOT NULL THEN hour_17_waiting_count_appointment END), 0)
            as hour_17_waiting_time_appointment,
        SUM(hour_18_waiting_time_appointment * hour_18_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_18_waiting_time_appointment IS NOT NULL THEN hour_18_waiting_count_appointment END), 0)
            as hour_18_waiting_time_appointment,
        SUM(hour_19_waiting_time_appointment * hour_19_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_19_waiting_time_appointment IS NOT NULL THEN hour_19_waiting_count_appointment END), 0)
            as hour_19_waiting_time_appointment,
        SUM(hour_20_waiting_time_appointment * hour_20_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_20_waiting_time_appointment IS NOT NULL THEN hour_20_waiting_count_appointment END), 0)
            as hour_20_waiting_time_appointment,
        SUM(hour_21_waiting_time_appointment * hour_21_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_21_waiting_time_appointment IS NOT NULL THEN hour_21_waiting_count_appointment END), 0)
            as hour_21_waiting_time_appointment,
        SUM(hour_22_waiting_time_appointment * hour_22_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_22_waiting_time_appointment IS NOT NULL THEN hour_22_waiting_count_appointment END), 0)
            as hour_22_waiting_time_appointment,
        SUM(hour_23_waiting_time_appointment * hour_23_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_23_waiting_time_appointment IS NOT NULL THEN hour_23_waiting_count_appointment END), 0)
            as hour_23_waiting_time_appointment,
        SUM(hour_00_estimated_waiting_time_appointment * hour_00_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_00_estimated_waiting_time_appointment IS NOT NULL THEN hour_00_waiting_count_appointment END), 0)
            as hour_00_estimated_waiting_time_appointment,
        SUM(hour_01_estimated_waiting_time_appointment * hour_01_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_01_estimated_waiting_time_appointment IS NOT NULL THEN hour_01_waiting_count_appointment END), 0)
            as hour_01_estimated_waiting_time_appointment,
        SUM(hour_02_estimated_waiting_time_appointment * hour_02_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_02_estimated_waiting_time_appointment IS NOT NULL THEN hour_02_waiting_count_appointment END), 0)
            as hour_02_estimated_waiting_time_appointment,
        SUM(hour_03_estimated_waiting_time_appointment * hour_03_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_03_estimated_waiting_time_appointment IS NOT NULL THEN hour_03_waiting_count_appointment END), 0)
            as hour_03_estimated_waiting_time_appointment,
        SUM(hour_04_estimated_waiting_time_appointment * hour_04_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_04_estimated_waiting_time_appointment IS NOT NULL THEN hour_04_waiting_count_appointment END), 0)
            as hour_04_estimated_waiting_time_appointment,
        SUM(hour_05_estimated_waiting_time_appointment * hour_05_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_05_estimated_waiting_time_appointment IS NOT NULL THEN hour_05_waiting_count_appointment END), 0)
            as hour_05_estimated_waiting_time_appointment,
        SUM(hour_06_estimated_waiting_time_appointment * hour_06_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_06_estimated_waiting_time_appointment IS NOT NULL THEN hour_06_waiting_count_appointment END), 0)
            as hour_06_estimated_waiting_time_appointment,
        SUM(hour_07_estimated_waiting_time_appointment * hour_07_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_07_estimated_waiting_time_appointment IS NOT NULL THEN hour_07_waiting_count_appointment END), 0)
            as hour_07_estimated_waiting_time_appointment,
        SUM(hour_08_estimated_waiting_time_appointment * hour_08_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_08_estimated_waiting_time_appointment IS NOT NULL THEN hour_08_waiting_count_appointment END), 0)
            as hour_08_estimated_waiting_time_appointment,
        SUM(hour_09_estimated_waiting_time_appointment * hour_09_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_09_estimated_waiting_time_appointment IS NOT NULL THEN hour_09_waiting_count_appointment END), 0)
            as hour_09_estimated_waiting_time_appointment,
        SUM(hour_10_estimated_waiting_time_appointment * hour_10_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_10_estimated_waiting_time_appointment IS NOT NULL THEN hour_10_waiting_count_appointment END), 0)
            as hour_10_estimated_waiting_time_appointment,
        SUM(hour_11_estimated_waiting_time_appointment * hour_11_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_11_estimated_waiting_time_appointment IS NOT NULL THEN hour_11_waiting_count_appointment END), 0)
            as hour_11_estimated_waiting_time_appointment,
        SUM(hour_12_estimated_waiting_time_appointment * hour_12_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_12_estimated_waiting_time_appointment IS NOT NULL THEN hour_12_waiting_count_appointment END), 0)
            as hour_12_estimated_waiting_time_appointment,
        SUM(hour_13_estimated_waiting_time_appointment * hour_13_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_13_estimated_waiting_time_appointment IS NOT NULL THEN hour_13_waiting_count_appointment END), 0)
            as hour_13_estimated_waiting_time_appointment,
        SUM(hour_14_estimated_waiting_time_appointment * hour_14_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_14_estimated_waiting_time_appointment IS NOT NULL THEN hour_14_waiting_count_appointment END), 0)
            as hour_14_estimated_waiting_time_appointment,
        SUM(hour_15_estimated_waiting_time_appointment * hour_15_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_15_estimated_waiting_time_appointment IS NOT NULL THEN hour_15_waiting_count_appointment END), 0)
            as hour_15_estimated_waiting_time_appointment,
        SUM(hour_16_estimated_waiting_time_appointment * hour_16_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_16_estimated_waiting_time_appointment IS NOT NULL THEN hour_16_waiting_count_appointment END), 0)
            as hour_16_estimated_waiting_time_appointment,
        SUM(hour_17_estimated_waiting_time_appointment * hour_17_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_17_estimated_waiting_time_appointment IS NOT NULL THEN hour_17_waiting_count_appointment END), 0)
            as hour_17_estimated_waiting_time_appointment,
        SUM(hour_18_estimated_waiting_time_appointment * hour_18_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_18_estimated_waiting_time_appointment IS NOT NULL THEN hour_18_waiting_count_appointment END), 0)
            as hour_18_estimated_waiting_time_appointment,
        SUM(hour_19_estimated_waiting_time_appointment * hour_19_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_19_estimated_waiting_time_appointment IS NOT NULL THEN hour_19_waiting_count_appointment END), 0)
            as hour_19_estimated_waiting_time_appointment,
        SUM(hour_20_estimated_waiting_time_appointment * hour_20_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_20_estimated_waiting_time_appointment IS NOT NULL THEN hour_20_waiting_count_appointment END), 0)
            as hour_20_estimated_waiting_time_appointment,
        SUM(hour_21_estimated_waiting_time_appointment * hour_21_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_21_estimated_waiting_time_appointment IS NOT NULL THEN hour_21_waiting_count_appointment END), 0)
            as hour_21_estimated_waiting_time_appointment,
        SUM(hour_22_estimated_waiting_time_appointment * hour_22_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_22_estimated_waiting_time_appointment IS NOT NULL THEN hour_22_waiting_count_appointment END), 0)
            as hour_22_estimated_waiting_time_appointment,
        SUM(hour_23_estimated_waiting_time_appointment * hour_23_waiting_count_appointment)
            / NULLIF(SUM(CASE WHEN hour_23_estimated_waiting_time_appointment IS NOT NULL THEN hour_23_waiting_count_appointment END), 0)
            as hour_23_estimated_waiting_time_appointment,
        SUM(hour_00_way_time_appointment * COALESCE(hour_00_way_count_appointment, hour_00_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_00_way_count_appointment, hour_00_waiting_count_appointment)), 0)
            as hour_00_way_time_appointment,
        SUM(hour_01_way_time_appointment * COALESCE(hour_01_way_count_appointment, hour_01_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_01_way_count_appointment, hour_01_waiting_count_appointment)), 0)
            as hour_01_way_time_appointment,
        SUM(hour_02_way_time_appointment * COALESCE(hour_02_way_count_appointment, hour_02_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_02_way_count_appointment, hour_02_waiting_count_appointment)), 0)
            as hour_02_way_time_appointment,
        SUM(hour_03_way_time_appointment * COALESCE(hour_03_way_count_appointment, hour_03_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_03_way_count_appointment, hour_03_waiting_count_appointment)), 0)
            as hour_03_way_time_appointment,
        SUM(hour_04_way_time_appointment * COALESCE(hour_04_way_count_appointment, hour_04_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_04_way_count_appointment, hour_04_waiting_count_appointment)), 0)
            as hour_04_way_time_appointment,
        SUM(hour_05_way_time_appointment * COALESCE(hour_05_way_count_appointment, hour_05_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_05_way_count_appointment, hour_05_waiting_count_appointment)), 0)
            as hour_05_way_time_appointment,
        SUM(hour_06_way_time_appointment * COALESCE(hour_06_way_count_appointment, hour_06_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_06_way_count_appointment, hour_06_waiting_count_appointment)), 0)
            as hour_06_way_time_appointment,
        SUM(hour_07_way_time_appointment * COALESCE(hour_07_way_count_appointment, hour_07_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_07_way_count_appointment, hour_07_waiting_count_appointment)), 0)
            as hour_07_way_time_appointment,
        SUM(hour_08_way_time_appointment * COALESCE(hour_08_way_count_appointment, hour_08_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_08_way_count_appointment, hour_08_waiting_count_appointment)), 0)
            as hour_08_way_time_appointment,
        SUM(hour_09_way_time_appointment * COALESCE(hour_09_way_count_appointment, hour_09_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_09_way_count_appointment, hour_09_waiting_count_appointment)), 0)
            as hour_09_way_time_appointment,
        SUM(hour_10_way_time_appointment * COALESCE(hour_10_way_count_appointment, hour_10_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_10_way_count_appointment, hour_10_waiting_count_appointment)), 0)
            as hour_10_way_time_appointment,
        SUM(hour_11_way_time_appointment * COALESCE(hour_11_way_count_appointment, hour_11_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_11_way_count_appointment, hour_11_waiting_count_appointment)), 0)
            as hour_11_way_time_appointment,
        SUM(hour_12_way_time_appointment * COALESCE(hour_12_way_count_appointment, hour_12_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_12_way_count_appointment, hour_12_waiting_count_appointment)), 0)
            as hour_12_way_time_appointment,
        SUM(hour_13_way_time_appointment * COALESCE(hour_13_way_count_appointment, hour_13_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_13_way_count_appointment, hour_13_waiting_count_appointment)), 0)
            as hour_13_way_time_appointment,
        SUM(hour_14_way_time_appointment * COALESCE(hour_14_way_count_appointment, hour_14_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_14_way_count_appointment, hour_14_waiting_count_appointment)), 0)
            as hour_14_way_time_appointment,
        SUM(hour_15_way_time_appointment * COALESCE(hour_15_way_count_appointment, hour_15_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_15_way_count_appointment, hour_15_waiting_count_appointment)), 0)
            as hour_15_way_time_appointment,
        SUM(hour_16_way_time_appointment * COALESCE(hour_16_way_count_appointment, hour_16_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_16_way_count_appointment, hour_16_waiting_count_appointment)), 0)
            as hour_16_way_time_appointment,
        SUM(hour_17_way_time_appointment * COALESCE(hour_17_way_count_appointment, hour_17_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_17_way_count_appointment, hour_17_waiting_count_appointment)), 0)
            as hour_17_way_time_appointment,
        SUM(hour_18_way_time_appointment * COALESCE(hour_18_way_count_appointment, hour_18_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_18_way_count_appointment, hour_18_waiting_count_appointment)), 0)
            as hour_18_way_time_appointment,
        SUM(hour_19_way_time_appointment * COALESCE(hour_19_way_count_appointment, hour_19_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_19_way_count_appointment, hour_19_waiting_count_appointment)), 0)
            as hour_19_way_time_appointment,
        SUM(hour_20_way_time_appointment * COALESCE(hour_20_way_count_appointment, hour_20_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_20_way_count_appointment, hour_20_waiting_count_appointment)), 0)
            as hour_20_way_time_appointment,
        SUM(hour_21_way_time_appointment * COALESCE(hour_21_way_count_appointment, hour_21_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_21_way_count_appointment, hour_21_waiting_count_appointment)), 0)
            as hour_21_way_time_appointment,
        SUM(hour_22_way_time_appointment * COALESCE(hour_22_way_count_appointment, hour_22_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_22_way_count_appointment, hour_22_waiting_count_appointment)), 0)
            as hour_22_way_time_appointment,
        SUM(hour_23_way_time_appointment * COALESCE(hour_23_way_count_appointment, hour_23_waiting_count_appointment))
            / NULLIF(SUM(COALESCE(hour_23_way_count_appointment, hour_23_waiting_count_appointment)), 0)
            as hour_23_way_time_appointment,
        SUM(COALESCE(hour_00_way_count_appointment, hour_00_waiting_count_appointment))
            as hour_00_way_count_appointment,
        SUM(COALESCE(hour_01_way_count_appointment, hour_01_waiting_count_appointment))
            as hour_01_way_count_appointment,
        SUM(COALESCE(hour_02_way_count_appointment, hour_02_waiting_count_appointment))
            as hour_02_way_count_appointment,
        SUM(COALESCE(hour_03_way_count_appointment, hour_03_waiting_count_appointment))
            as hour_03_way_count_appointment,
        SUM(COALESCE(hour_04_way_count_appointment, hour_04_waiting_count_appointment))
            as hour_04_way_count_appointment,
        SUM(COALESCE(hour_05_way_count_appointment, hour_05_waiting_count_appointment))
            as hour_05_way_count_appointment,
        SUM(COALESCE(hour_06_way_count_appointment, hour_06_waiting_count_appointment))
            as hour_06_way_count_appointment,
        SUM(COALESCE(hour_07_way_count_appointment, hour_07_waiting_count_appointment))
            as hour_07_way_count_appointment,
        SUM(COALESCE(hour_08_way_count_appointment, hour_08_waiting_count_appointment))
            as hour_08_way_count_appointment,
        SUM(COALESCE(hour_09_way_count_appointment, hour_09_waiting_count_appointment))
            as hour_09_way_count_appointment,
        SUM(COALESCE(hour_10_way_count_appointment, hour_10_waiting_count_appointment))
            as hour_10_way_count_appointment,
        SUM(COALESCE(hour_11_way_count_appointment, hour_11_waiting_count_appointment))
            as hour_11_way_count_appointment,
        SUM(COALESCE(hour_12_way_count_appointment, hour_12_waiting_count_appointment))
            as hour_12_way_count_appointment,
        SUM(COALESCE(hour_13_way_count_appointment, hour_13_waiting_count_appointment))
            as hour_13_way_count_appointment,
        SUM(COALESCE(hour_14_way_count_appointment, hour_14_waiting_count_appointment))
            as hour_14_way_count_appointment,
        SUM(COALESCE(hour_15_way_count_appointment, hour_15_waiting_count_appointment))
            as hour_15_way_count_appointment,
        SUM(COALESCE(hour_16_way_count_appointment, hour_16_waiting_count_appointment))
            as hour_16_way_count_appointment,
        SUM(COALESCE(hour_17_way_count_appointment, hour_17_waiting_count_appointment))
            as hour_17_way_count_appointment,
        SUM(COALESCE(hour_18_way_count_appointment, hour_18_waiting_count_appointment))
            as hour_18_way_count_appointment,
        SUM(COALESCE(hour_19_way_count_appointment, hour_19_waiting_count_appointment))
            as hour_19_way_count_appointment,
        SUM(COALESCE(hour_20_way_count_appointment, hour_20_waiting_count_appointment))
            as hour_20_way_count_appointment,
        SUM(COALESCE(hour_21_way_count_appointment, hour_21_waiting_count_appointment))
            as hour_21_way_count_appointment,
        SUM(COALESCE(hour_22_way_count_appointment, hour_22_waiting_count_appointment))
            as hour_22_way_count_appointment,
        SUM(COALESCE(hour_23_way_count_appointment, hour_23_waiting_count_appointment))
            as hour_23_way_count_appointment,
        SUM(hour_00_waiting_count_appointment) as hour_00_waiting_count_appointment,
        SUM(hour_01_waiting_count_appointment) as hour_01_waiting_count_appointment,
        SUM(hour_02_waiting_count_appointment) as hour_02_waiting_count_appointment,
        SUM(hour_03_waiting_count_appointment) as hour_03_waiting_count_appointment,
        SUM(hour_04_waiting_count_appointment) as hour_04_waiting_count_appointment,
        SUM(hour_05_waiting_count_appointment) as hour_05_waiting_count_appointment,
        SUM(hour_06_waiting_count_appointment) as hour_06_waiting_count_appointment,
        SUM(hour_07_waiting_count_appointment) as hour_07_waiting_count_appointment,
        SUM(hour_08_waiting_count_appointment) as hour_08_waiting_count_appointment,
        SUM(hour_09_waiting_count_appointment) as hour_09_waiting_count_appointment,
        SUM(hour_10_waiting_count_appointment) as hour_10_waiting_count_appointment,
        SUM(hour_11_waiting_count_appointment) as hour_11_waiting_count_appointment,
        SUM(hour_12_waiting_count_appointment) as hour_12_waiting_count_appointment,
        SUM(hour_13_waiting_count_appointment) as hour_13_waiting_count_appointment,
        SUM(hour_14_waiting_count_appointment) as hour_14_waiting_count_appointment,
        SUM(hour_15_waiting_count_appointment) as hour_15_waiting_count_appointment,
        SUM(hour_16_waiting_count_appointment) as hour_16_waiting_count_appointment,
        SUM(hour_17_waiting_count_appointment) as hour_17_waiting_count_appointment,
        SUM(hour_18_waiting_count_appointment) as hour_18_waiting_count_appointment,
        SUM(hour_19_waiting_count_appointment) as hour_19_waiting_count_appointment,
        SUM(hour_20_waiting_count_appointment) as hour_20_waiting_count_appointment,
        SUM(hour_21_waiting_count_appointment) as hour_21_waiting_count_appointment,
        SUM(hour_22_waiting_count_appointment) as hour_22_waiting_count_appointment,
        SUM(hour_23_waiting_count_appointment) as hour_23_waiting_count_appointment
    ";
    const QUERY_READ_DAY = "
        SELECT
            standortid,
            `datum` AS datum,
            " . self::WAITING_VALUES . "
        FROM " . self::TABLE . "
        WHERE
            `standortid` IN (:scopeid) AND
            `datum` BETWEEN :datestart AND :dateend
        GROUP BY `datum`
        ORDER BY `datum` ASC
    ";

    //PLEASE REMEMBER THE REALY COOL DYNAMIC VERSION
    const QUERY_READ_MONTH = "
        SELECT
            standortid,
            DATE_FORMAT(`datum`, '%Y-%m') as datum,
            " . self::WAITING_VALUES . "
        FROM " . self::TABLE . "
        WHERE
            `standortid` = :scopeid AND
            `datum` BETWEEN :datestart AND :dateend
        GROUP BY DATE_FORMAT(`datum`, '%Y-%m')
        ORDER BY DATE_FORMAT(`datum`, '%Y-%m') ASC
    ";

    const QUERY_READ_QUARTER = "
        SELECT
            standortid,
            CONCAT(YEAR(w.`datum`),'-',QUARTER(w.`datum`)) as datum,
            " . self::WAITING_VALUES . "
        FROM " . self::TABLE . " w
        WHERE
            w.`standortid` = :scopeid AND
            w.`datum` BETWEEN :datestart AND :dateend
        GROUP BY CONCAT(YEAR(w.`datum`),'-',QUARTER(w.`datum`))
        ORDER BY CONCAT(YEAR(w.`datum`),'-',QUARTER(w.`datum`)) ASC
    ";

    const QUERY_SUBJECTS = '
        SELECT
            scope.`StandortID` as subject,
            periodstart,
            periodend,
            CONCAT(scope.`Bezeichnung`, " ", scope.`standortinfozeile`) AS description
        FROM ' . \BO\Zmsbackend\Query\Scope::TABLE . ' AS scope
            INNER JOIN
              (
          SELECT
            w.standortid as scopeid,
            MIN(w.`datum`) AS periodstart,
            MAX(w.`datum`) AS periodend
          FROM ' . self::TABLE . ' w
          group by scopeid
        )
            maxAndminDate ON maxAndminDate.`scopeid` = scope.`StandortID`
        GROUP BY scope.`StandortID`
        ORDER BY scope.`StandortID` ASC, periodstart DESC
    ';

    const QUERY_PERIODLIST_DAY = '
        SELECT
            `datum`
        FROM ' . self::TABLE . ' AS w
        WHERE `standortid` = :scopeid
        ORDER BY `datum` ASC
    ';

    const QUERY_PERIODLIST_MONTH = '
        SELECT DISTINCT DATE_FORMAT(`datum`,"%Y-%m") AS date
        FROM ' . self::TABLE . ' AS w
        WHERE `standortid` = :scopeid
        ORDER BY `datum` ASC
    ';

    const QUERY_CREATE = '
        INSERT INTO ' . self::TABLE . ' SET
            `standortid` = :scopeid,
            `datum` = :date
    ';

    /**
     * For backward compatibility on db table optimization, we have to convert the field name
     * Drawback: No prepared statement using the date
     */
    public static function getQuerySelectByDateTime(\DateTimeInterface $date, bool $withAppointment = false): string
    {
        $hourSuffix = $withAppointment ? 'appointment' : 'spontaneous';

        $query = sprintf(
            "SELECT
                `hour_%s_estimated_waiting_time_%s` AS waitingcalculated,
                `hour_%s_waiting_count_%s` AS waitingcount,
                `hour_%s_waiting_time_%s` AS waitingtime,
                `hour_%s_way_time_%s` AS waytime
             FROM %s
             WHERE `standortid` = :scopeid
                AND `datum` = :date
                AND :hour IS NOT NULL
            ",
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix,
            self::TABLE
        );
        return $query;
    }

    /**
     * For backward compatibility on db table optimization, we have to convert the field name
     * Drawback: No prepared statement using the date
     */
    public static function getQueryUpdateByDateTime(\DateTimeInterface $date, bool $withAppointment = false): string
    {
        $hourSuffix = $withAppointment ? 'appointment' : 'spontaneous';

        $query = sprintf(
            "UPDATE %s
             SET
                `hour_%s_estimated_waiting_time_%s`= :waitingcalculated,
                `hour_%s_waiting_count_%s` = :waitingcount,
                `hour_%s_waiting_time_%s` = :waitingtime,
                `hour_%s_way_time_%s` = :waytime
             WHERE `standortid` = :scopeid
                AND `datum` = :date
                AND :hour IS NOT NULL
            ",
            self::TABLE,
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix,
            $date->format('H'),
            $hourSuffix
        );
        return $query;
    }
}
