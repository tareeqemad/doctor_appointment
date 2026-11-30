<?php

namespace App\Enums;

enum IdentifierType: string
{
    case LegacyChartNumber = 'legacy_chart_number';
    case ExternalSystemId = 'external_system_id';
    case DriversLicense = 'drivers_license';
}
