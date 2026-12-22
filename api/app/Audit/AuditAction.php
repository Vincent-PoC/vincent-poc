<?php

namespace App\Audit;

/** Every action the audit log records. */
enum AuditAction: string
{
    case LoginSucceeded = 'login.succeeded';
    case LoginFailed = 'login.failed';
    case Logout = 'logout';
    case ImportStaged = 'import.staged';
    case ImportRejected = 'import.rejected';
    case ImportConfirmed = 'import.confirmed';
    case ImportDiscarded = 'import.discarded';
    case ImportRolledBack = 'import.rolled_back';
    /** The kept Excel file of an import was downloaded. */
    case ImportFileDownloaded = 'import.file_downloaded';
    /** evcs:import on the command line: staged and confirmed at once. */
    case ImportCommand = 'import.command';
    /** A row of a pending import corrected in the preview. */
    case ImportRowEdited = 'import.row_edited';
    /** A row of a pending import left out in the preview. */
    case ImportRowExcluded = 'import.row_excluded';
    /** A row added to a pending import in the preview. */
    case ImportRowAdded = 'import.row_added';
    /** The live data opened for editing: its kept file staged again, with its fixes. */
    case ImportEditStarted = 'import.edit_started';
    /** An admin asked for ST's website to be checked now for a newer register. */
    case StCheckStarted = 'import.st_check_started';
    /** The daily or weekly operations report was emailed to the admin. */
    case OpsDigestSent = 'ops.digest_sent';
    /** An admin started the nightly load test from the Ops page. */
    case OpsLoadTestStarted = 'ops.load_test_started';
    /** The main admin added an admin account. */
    case UserCreated = 'user.created';
    /** The main admin renamed an admin account. */
    case UserUpdated = 'user.updated';
    /** The main admin set a new password for an admin account. */
    case UserPasswordReset = 'user.password_reset';
    /** The main admin changed which admin pages an account may use. */
    case UserPermissionsChanged = 'user.permissions_changed';
    case UserDisabled = 'user.disabled';
    case UserEnabled = 'user.enabled';
    /** The main admin downloaded the audit log as CSV. */
    case AuditExported = 'audit.exported';
    /** An admin changed their own password. */
    case PasswordChanged = 'user.password_changed';
}
