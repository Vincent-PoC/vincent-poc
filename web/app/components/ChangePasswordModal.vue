<script setup lang="ts">
// An admin (not the main admin, whose password is ADMIN_PASSWORD) changes
// their own password. Other sessions of the account are signed out.
const open = defineModel<boolean>('open', { required: true })
const { request } = useAdmin()

const current = ref('')
const next = ref('')
const repeat = ref('')
const saving = ref(false)
const error = ref('')
const done = ref(false)

watch(open, (isOpen) => {
  if (!isOpen) return
  current.value = ''
  next.value = ''
  repeat.value = ''
  error.value = ''
  done.value = false
})

async function save() {
  error.value = ''
  if (next.value !== repeat.value) {
    error.value = 'The new passwords do not match.'
    return
  }
  saving.value = true
  try {
    await request('/api/admin/me/password', {
      method: 'POST',
      body: { current_password: current.value, password: next.value, password_confirmation: repeat.value },
    })
    done.value = true
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <UModal
    v-model:open="open"
    title="Change your password"
    description="You stay logged in here; any other session of yours is logged out."
  >
    <template #body>
      <UAlert
        v-if="done"
        data-testid="password-changed"
        color="success"
        variant="subtle"
        icon="i-lucide-circle-check"
        title="Password changed. Use the new one next time you log in."
      />
      <form
        v-else
        id="own-password-form"
        class="space-y-4"
        @submit.prevent="save"
      >
        <UFormField
          label="Current password"
          required
        >
          <PasswordInput
            v-model="current"
            autocomplete="current-password"
            data-testid="current-password"
          />
        </UFormField>
        <UFormField
          label="New password"
          required
          help="At least 12 characters."
        >
          <PasswordInput
            v-model="next"
            autocomplete="new-password"
            data-testid="new-password"
          />
        </UFormField>
        <UFormField
          label="New password again"
          required
        >
          <PasswordInput
            v-model="repeat"
            autocomplete="new-password"
            data-testid="repeat-password"
          />
        </UFormField>
      </form>
      <UAlert
        v-if="error"
        class="mt-4"
        role="alert"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="error"
      />
    </template>
    <template #footer>
      <div class="flex w-full justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          :label="done ? 'Done' : 'Cancel'"
          @click="open = false"
        />
        <UButton
          v-if="!done"
          type="submit"
          form="own-password-form"
          icon="i-lucide-key-round"
          label="Change password"
          :loading="saving"
          :disabled="!current || !next || !repeat"
          data-testid="save-password"
        />
      </div>
    </template>
  </UModal>
</template>
