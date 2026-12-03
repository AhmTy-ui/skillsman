<?php

namespace App\Enums;

enum VerificationLevel: string
{
    case IdentityChecked = 'identity_checked';
    case SkillsEvidenceChecked = 'skills_evidence_checked';
    case LicensedWhereRequired = 'licensed_where_required';

    public function providerStatus(): ProviderVerificationStatus
    {
        return ProviderVerificationStatus::from($this->value);
    }
}
