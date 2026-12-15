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
    /** An admin changed the row in the import preview, before confirming it. */
    case ManualFix = 'manual_fix';
    /** An admin left the row out of the import in the preview, before confirming it. */
    case RowExcluded = 'row_excluded';
    /** An admin added the row, with a reason: it is not in the Energy Commission's export. */
    case RowAdded = 'row_added';

    public function description(): string
    {
        return match ($this) {
            self::DuplicateLicence => 'Licence number appears on more than one row. All rows are kept.',
            self::ExactDuplicate => 'Row identical to an earlier one apart from BIL. Only the first is kept.',
            self::SpecUnparsed => 'Charger spec text cannot be parsed or disagrees with the AC/DC columns. Left out of power bands.',
            self::KwMismatch => 'Spec kW total differs from the installed capacity column. The column is used.',
            self::ValidityFormatFixed => 'Validity period reformatted (missing separator or two-digit year).',
            self::DateInvalid => 'Validity period unreadable or ends before it starts. Dates left empty; left out of the trend.',
            self::LicencePrefixFixed => 'Licence number normalised to "LA a/b/c/d (D-EVCS)".',
            self::NameAliasApplied => 'Holder or district spelling variant merged.',
            self::ManualFix => 'Corrected by an admin before the import was made live; the cleaning rules ran again on the corrected row.',
            self::RowExcluded => 'Left out of the import by an admin before it was made live, with a reason.',
            self::RowAdded => 'Added by an admin, with a reason; not in the Energy Commission export. The cleaning rules ran on it.',
        };
    }

    /**
     * Fixed issues were repaired during import. The others stay flagged and
     * lower the Data Health Score.
     */
    public function isFixed(): bool
    {
        return in_array($this, [self::ValidityFormatFixed, self::LicencePrefixFixed, self::NameAliasApplied, self::ManualFix, self::RowExcluded, self::RowAdded], true);
    }
}
