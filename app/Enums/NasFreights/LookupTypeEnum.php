<?php

namespace App\Enums\NasFreights;

/** Which dropdown list a row of nas_freights_lookups belongs to. */
enum LookupTypeEnum: string
{
    case EXPORT_INCOTERM = 'export_incoterm';
    case EXPORT_POL = 'export_pol';
    case EXPORT_POD = 'export_pod';
}
