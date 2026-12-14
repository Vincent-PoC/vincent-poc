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
    /** evcs:import on the command line: staged and confirmed at once. */
    case ImportCommand = 'import.command';
    /** The daily or weekly operations report was emailed to the admin. */
    case OpsDigestSent = 'ops.digest_sent';
}
