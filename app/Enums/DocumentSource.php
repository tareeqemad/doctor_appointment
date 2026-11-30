<?php

namespace App\Enums;

enum DocumentSource: string
{
    case Staff = 'staff';
    case PatientUpload = 'patient_upload';
    case Import = 'import';
    case Generated = 'generated';
}
