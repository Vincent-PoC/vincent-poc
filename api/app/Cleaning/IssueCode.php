<?php

namespace App\Cleaning;

/**
 * Stable codes written to import_issues. The API and the Data Quality page
 * depend on these values: do not rename them.
 */
enum IssueCode: string
{
    case DuplicateLicence = 'duplicate_licence';
    case ExactDuplicate = 'exact_duplicate';
    case SpecUnparsed = 'spec_unparsed';
    case KwMismatch = 'kw_mismatch';
    case ValidityFormatFixed = 'validity_format_fixed';
    case DateInvalid = 'date_invalid';
    case LicencePrefixFixed = 'licence_prefix_fixed';
    case NameAliasApplied = 'name_alias_applied';

    /**
     * Fixed issues were repaired during import. The others stay flagged and
     * lower the Data Health Score.
     */
    public function isFixed(): bool
    {
        return in_array($this, [self::ValidityFormatFixed, self::LicencePrefixFixed, self::NameAliasApplied], true);
    }
}
