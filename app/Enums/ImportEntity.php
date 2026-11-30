<?php

namespace App\Enums;

/** What a legacy import file contains. */
enum ImportEntity: string
{
    case Patients = 'patients';
    case Appointments = 'appointments';
    case InsurancePolicies = 'insurance_policies';
    case Providers = 'providers';
}
