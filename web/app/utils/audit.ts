import type { AuditActionCode, AuditEntry, ImportRowField } from '~/types/api'
import { ROW_FIELDS } from '~/utils/importRows'
import { formatInt } from '~/utils/format'

/** Each action with a word and an icon (never colour alone). */
export const AUDIT_ACTIONS: Record<AuditActionCode, { label: string, icon: string, color: 'success' | 'warning' | 'error' | 'neutral' | 'primary' }> = {
  'login.succeeded': { label: 'Logged in', icon: 'i-lucide-log-in', color: 'neutral' },
  'login.failed': { label: 'Failed log-in', icon: 'i-lucide-shield-alert', color: 'error' },
  'logout': { label: 'Logged out', icon: 'i-lucide-log-out', color: 'neutral' },
  'import.staged': { label: 'Uploaded for review', icon: 'i-lucide-upload', color: 'warning' },
  'import.rejected': { label: 'Upload refused', icon: 'i-lucide-file-x', color: 'error' },
  'import.confirmed': { label: 'Import made live', icon: 'i-lucide-circle-check', color: 'success' },
  'import.discarded': { label: 'Upload discarded', icon: 'i-lucide-trash-2', color: 'neutral' },
  'import.rolled_back': { label: 'Rolled back', icon: 'i-lucide-undo-2', color: 'warning' },
  'import.command': { label: 'Imported (command line)', icon: 'i-lucide-terminal', color: 'primary' },
  'import.file_downloaded': { label: 'File downloaded', icon: 'i-lucide-file-down', color: 'neutral' },
  'import.row_edited': { label: 'Licence corrected', icon: 'i-lucide-pencil', color: 'warning' },
  'import.row_excluded': { label: 'Licence left out', icon: 'i-lucide-eye-off', color: 'warning' },
  'import.row_added': { label: 'Licence added', icon: 'i-lucide-plus', color: 'warning' },
  'import.edit_started': { label: 'Live data opened for an update', icon: 'i-lucide-file-pen', color: 'warning' },
  'import.st_check_started': { label: 'ST website checked', icon: 'i-lucide-refresh-cw', color: 'neutral' },
  'ops.digest_sent': { label: 'Ops report emailed', icon: 'i-lucide-mail', color: 'neutral' },
  'ops.load_test_started': { label: 'Load test started', icon: 'i-lucide-gauge', color: 'primary' },
  'user.created': { label: 'Admin added', icon: 'i-lucide-user-plus', color: 'primary' },
  'user.updated': { label: 'Admin renamed', icon: 'i-lucide-user-pen', color: 'neutral' },
  'user.password_reset': { label: 'Password reset', icon: 'i-lucide-key-round', color: 'warning' },
  'user.permissions_changed': { label: 'Access changed', icon: 'i-lucide-shield-check', color: 'warning' },
  'user.disabled': { label: 'Admin disabled', icon: 'i-lucide-user-x', color: 'error' },
  'user.enabled': { label: 'Admin enabled', icon: 'i-lucide-user-check', color: 'success' },
  'audit.exported': { label: 'Audit log downloaded', icon: 'i-lucide-file-down', color: 'neutral' },
  'user.password_changed': { label: 'Own password changed', icon: 'i-lucide-key-round', color: 'neutral' },
}

/** The details of an entry as one line, e.g. "next.xlsx · 15 rows read · 14 imported · score 40.0 · 2 warnings". */
export function describeDetails(entry: AuditEntry): string {
  const d = entry.details
  if (!d) return ''
  const parts: string[] = []
  if (d.filename) parts.push(String(d.filename))
  if (typeof d.rows_read === 'number') parts.push(`${formatInt(d.rows_read)} rows read`)
  if (typeof d.rows_imported === 'number') parts.push(`${formatInt(d.rows_imported)} imported`)
  if (typeof d.health_score === 'number') parts.push(`score ${d.health_score.toFixed(1)}`)
  if (typeof d.warnings === 'number') parts.push(d.warnings === 1 ? '1 warning' : `${d.warnings} warnings`)
  if (typeof d.from_import === 'number' && typeof d.to_import === 'number') parts.push(`import #${d.from_import} → #${d.to_import}`)
  if (typeof d.edit_of === 'number') parts.push(`copy of import #${d.edit_of}`)
  if (typeof d.source_row === 'number') parts.push(`row ${d.source_row}`)
  if (entry.action === 'import.row_added' && d.values && typeof d.values === 'object') parts.push(String((d.values as Record<string, unknown>).licence_no ?? ''))
  if (d.changes && typeof d.changes === 'object') {
    for (const [field, change] of Object.entries(d.changes as Record<string, { from: string, to: string }>)) {
      parts.push(`${ROW_FIELDS[field as ImportRowField]?.label ?? field}: ${change.from || '(empty)'} → ${change.to || '(empty)'}`)
    }
  }
  if (entry.action === 'user.created' && d.name) parts.push(String(d.name))
  if (entry.action === 'user.created' && d.pages) parts.push(`pages: ${String(d.pages)}`)
  if (entry.action === 'user.permissions_changed' && typeof d.from === 'string' && typeof d.to === 'string') parts.push(`Pages: ${d.from} → ${d.to}`)
  if (entry.action === 'user.updated' && typeof d.from === 'string' && typeof d.to === 'string') parts.push(`Name: ${d.from} → ${d.to}`)
  if (d.reason) parts.push(String(d.reason))
  if (d.sent_by) parts.push(`sent by ${String(d.sent_by)}`)
  if (entry.action === 'audit.exported' && d.action) parts.push(`only "${AUDIT_ACTIONS[d.action as AuditActionCode]?.label ?? String(d.action)}"`)
  if (typeof d.load_vus === 'number' && typeof d.spike_vus === 'number') parts.push(`${d.load_vus} load / ${d.spike_vus} spike VUs`)
  if (d.status === 'ok') parts.push('all clear')
  if (d.status === 'attention') parts.push('needs attention')
  return parts.join(' · ')
}

/** "Chrome 159 on Windows"-style hints are unreliable; show the raw string shortened. */
export function shortAgent(agent: string | null, max = 40): string {
  if (!agent) return ''
  return agent.length > max ? `${agent.slice(0, max - 1)}…` : agent
}
