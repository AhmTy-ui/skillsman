<?php

namespace App\Enums;

/**
 * Provider-level verification state. The public badge must describe the actual check
 * performed and must never imply a safety or quality guarantee.
 */
enum ProviderVerificationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case IdentityChecked = 'identity_checked';
    case SkillsEvidenceChecked = 'skills_evidence_checked';
    case LicensedWhereRequired = 'licensed_where_required';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Expired = 'expired';

    public function badgeLabel(): string
    {
        return match ($this) {
            self::IdentityChecked => 'Identity checked',
            self::SkillsEvidenceChecked => 'Skills evidence reviewed',
            self::LicensedWhereRequired => 'Licence checked',
            self::Submitted, self::InReview => 'Verification in progress',
            self::Suspended => 'Suspended',
            default => 'Not yet verified',
        };
    }

    public function badgeExplanation(): string
    {
        return match ($this) {
            self::IdentityChecked => 'Skillsman staff checked an identity document for this provider. This is not a guarantee of quality or safety.',
            self::SkillsEvidenceChecked => 'Skillsman staff checked identity and reviewed evidence of skills or experience. This is not a guarantee of quality or safety.',
            self::LicensedWhereRequired => 'Skillsman staff checked identity, skills evidence and a licence or certification required for this trade. This is not a guarantee of quality or safety.',
            self::Submitted, self::InReview => 'This provider has submitted evidence that has not yet been reviewed.',
            default => 'Skillsman has not checked this provider\'s identity or skills.',
        };
    }

    public function isVerifiedLevel(): bool
    {
        return in_array($this, [self::IdentityChecked, self::SkillsEvidenceChecked, self::LicensedWhereRequired], true);
    }
}
