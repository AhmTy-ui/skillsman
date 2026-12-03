<?php

namespace App\Enums;

enum PricingMode: string
{
    case Fixed = 'fixed';
    case Hourly = 'hourly';
    case Quote = 'quote';
    case InspectionRequired = 'inspection_required';
}
