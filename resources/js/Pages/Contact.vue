<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { nextTick, onMounted, ref } from 'vue'
import PublicLayout from '../Components/PublicLayout.vue'

defineProps<{ collectorKey: string }>()
const collectorAttribute = 'key' // Vue reserves a static key binding for VNode identity.
const contextTag = 'dragnsurvey-form-context'
const embedUrl = 'https://form.dragnsurvey.com/embed/v1/forms.js'
const messageField = '6b0de4f87cc59e571a0e0b22'
const emailControl = ref<HTMLInputElement | null>(null)
const messageControl = ref<HTMLTextAreaElement | null>(null)
const ready = ref(false)
const sending = ref(false)
const loadError = ref(false)
const submissionError = ref('')
const errors = ref<Record<string, string>>({})

type SurveyContext = HTMLElement & {
  submit(): Promise<{ status: number; body: { errors?: Record<string, string> } } | null>
}

async function submit(event: SubmitEvent) {
  const context = (event.currentTarget as HTMLFormElement).closest<SurveyContext>(contextTag)
  if (!ready.value || sending.value || !context) return

  sending.value = true
  errors.value = {}
  submissionError.value = ''
  try {
    const result = await context.submit()
    if (result?.status === 422 && result.body.errors) {
      errors.value = result.body.errors
      const invalid = errors.value.email ? emailControl : errors.value[messageField] ? messageControl : null
      if (invalid) {
        await nextTick()
        invalid.value?.focus()
        return
      }
    }
    if (!result || result.status < 200 || result.status >= 300) {
      submissionError.value = 'Your message could not be sent. Please try again.'
    }
  } catch {
    submissionError.value = 'Your message could not be sent. Please try again.'
  } finally {
    sending.value = false
  }
}

onMounted(() => {
  if (document.querySelector(`script[src="${embedUrl}"]`)) return

  const script = document.createElement('script')
  script.src = embedUrl
  script.addEventListener('error', () => {
    loadError.value = true
    script.remove()
  }, { once: true })
  document.head.appendChild(script)
})
</script>

<template>
  <Head title="Contact — Webhook Inspector" />
  <PublicLayout>
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
      <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">Contact Webhook Inspector</h1>
      <p class="mt-4 leading-7 text-zinc-300">Send us a question about Webhook Inspector, your account, or billing.</p>
      <div class="public-panel mt-8">
        <p v-if="loadError" role="alert">The contact form could not be loaded. Please reload the page to try again.</p>
        <p v-else-if="!ready" role="status">Loading contact form…</p>
        <component
          :is="contextTag"
          :[collectorAttribute].attr="collectorKey"
          class="contact-survey"
          @dragnsurvey:ready="ready = true"
          @dragnsurvey:error="loadError = !ready"
        >
          <form v-show="ready" class="dns-form" novalidate @submit.prevent="submit">
            <div class="dns-field">
              <label class="dns-label" for="contact-email">Email</label>
              <input
                id="contact-email"
                ref="emailControl"
                class="dns-input"
                name="email"
                type="email"
                autocomplete="email"
                required
                :aria-invalid="errors.email ? true : undefined"
                :aria-describedby="errors.email ? 'contact-email-error' : undefined"
              >
              <p v-if="errors.email" id="contact-email-error" class="dns-error" role="alert">{{ errors.email }}</p>
            </div>
            <div class="dns-field">
              <label class="dns-label" for="contact-message">Message</label>
              <textarea
                id="contact-message"
                ref="messageControl"
                class="dns-textarea"
                :name="messageField"
                rows="6"
                required
                :aria-invalid="errors[messageField] ? true : undefined"
                :aria-describedby="errors[messageField] ? 'contact-message-error' : undefined"
              ></textarea>
              <p v-if="errors[messageField]" id="contact-message-error" class="dns-error" role="alert">{{ errors[messageField] }}</p>
            </div>
            <p v-if="submissionError" class="dns-error" role="alert">{{ submissionError }}</p>
            <button class="dns-submit" type="submit" :disabled="sending">{{ sending ? 'Sending…' : 'Submit' }}</button>
          </form>
        </component>
      </div>
    </div>
  </PublicLayout>
</template>

<style>
.contact-survey {
  --dns-accent: #047857;
  --dns-border: #71717a;
  --dns-error: #fca5a5;
}

.contact-survey :focus-visible {
  outline: 2px solid #6ee7b7;
  outline-offset: 2px;
}

.contact-survey textarea.dns-textarea {
  min-height: calc(6lh + 1.3rem + 3px);
}
</style>
