<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import api from '../../services/api'

// Dates are South African calendar days, matching how the server buckets visits.
function saDate(offsetDays = 0) {
    return new Date(Date.now() + offsetDays * 86400000).toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' })
}

const PRESETS = [
    { label: 'Today', from: () => saDate(0), to: () => saDate(0) },
    { label: 'Last 7 days', from: () => saDate(-6), to: () => saDate(0) },
    { label: 'Last 30 days', from: () => saDate(-29), to: () => saDate(0) },
    { label: 'This month', from: () => saDate(0).slice(0, 8) + '01', to: () => saDate(0) },
    { label: 'Last 12 weeks', from: () => saDate(-83), to: () => saDate(0) },
]

const COLUMNS = [
    { key: 'loads', label: 'Page loads' },
    { key: 'visitors', label: 'Visitors' },
    { key: 'logged_in', label: 'Logged in' },
    { key: 'returning', label: 'Returning' },
]

const filters = reactive({ from: saDate(-29), to: saDate(0) })
const view = ref('daily')
const data = ref(null)
const loading = ref(true)
const errorMessage = ref('')

async function load() {
    loading.value = true
    errorMessage.value = ''
    try {
        const response = await api.get('/admin/analytics', { params: { ...filters } })
        data.value = response.data
    } catch (error) {
        errorMessage.value = error.response?.data?.message ?? 'Something went wrong loading analytics.'
    } finally {
        loading.value = false
    }
}

function applyPreset(preset) {
    filters.from = preset.from()
    filters.to = preset.to()
    load()
}

const isActive = (preset) => filters.from === preset.from() && filters.to === preset.to()

function percent(part, whole) {
    return whole ? `${Math.round((part / whole) * 100)}%` : '–'
}

const tiles = computed(() => {
    const t = data.value?.totals
    if (!t) return []
    return [
        { label: 'Page loads', value: t.loads, note: 'Every time the site was opened' },
        { label: 'Unique visitors', value: t.visitors, note: 'Different browsers' },
        { label: 'Logged in', value: t.logged_in, note: `${percent(t.logged_in, t.visitors)} of visitors signed in` },
        { label: 'Returning', value: t.returning, note: `${percent(t.returning, t.visitors)} had visited on an earlier day` },
        { label: 'Sign-ups', value: t.signups, note: 'New students and tutors' },
    ]
})

const rows = computed(() => (view.value === 'daily' ? data.value?.daily : data.value?.weekly) ?? [])

// Oldest → newest for the chart; the tables list newest first.
const chartRows = computed(() => [...rows.value].reverse())
const chartMax = computed(() => Math.max(1, ...chartRows.value.map((r) => r.visitors)))

function periodLabel(row) {
    if (view.value === 'daily') {
        return new Date(`${row.date}T12:00:00`).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short' })
    }
    const start = new Date(`${row.week_start}T12:00:00`)
    return `Week of ${start.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
}

onMounted(load)
</script>

<template>
    <div class="p-8">
        <h1 class="text-body text-2xl font-bold">Analytics</h1>
        <p class="mt-1 text-sm text-muted">
            Site traffic, sign-ups and returning visitors. Tag ad links with <code>?source=</code>, e.g.
            <code>tutoring.itslearnable.co.za/?source=tiktok</code>, <code>?source=facebook</code>, <code>?source=instagram</code>.
        </p>

        <div class="mt-6 flex flex-wrap items-center gap-2">
            <button
                v-for="preset in PRESETS"
                :key="preset.label"
                type="button"
                class="rounded-xl px-3.5 py-2 text-sm font-medium"
                :class="isActive(preset) ? 'bg-amber text-white' : 'border border-border text-body hover:brightness-95'"
                @click="applyPreset(preset)"
            >
                {{ preset.label }}
            </button>
            <input
                v-model="filters.from"
                type="date"
                class="focus:border-accent rounded-xl border border-border px-3.5 py-2 text-sm text-body outline-none"
                @change="load"
            />
            <span class="text-sm text-muted">to</span>
            <input
                v-model="filters.to"
                type="date"
                class="focus:border-accent rounded-xl border border-border px-3.5 py-2 text-sm text-body outline-none"
                @change="load"
            />
        </div>

        <p v-if="errorMessage" class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-600">{{ errorMessage }}</p>

        <div v-if="loading" class="flex justify-center py-24">
            <div class="border-amber h-10 w-10 animate-spin rounded-full border-4 border-t-transparent" />
        </div>

        <template v-else-if="data">
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <div v-for="tile in tiles" :key="tile.label" class="rounded-2xl bg-card p-5 shadow-elevated">
                    <p class="text-sm text-muted">{{ tile.label }}</p>
                    <p class="mt-1 text-3xl font-bold text-body tabular-nums">{{ tile.value.toLocaleString() }}</p>
                    <p class="mt-1 text-xs text-muted">{{ tile.note }}</p>
                </div>
            </div>

            <section class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-body">Traffic</h2>
                    <div class="flex gap-1 rounded-xl border border-border p-1">
                        <button
                            v-for="option in ['daily', 'weekly']"
                            :key="option"
                            type="button"
                            class="rounded-lg px-3 py-1 text-sm font-medium capitalize"
                            :class="view === option ? 'bg-amber text-white' : 'text-body'"
                            @click="view = option"
                        >
                            {{ option }}
                        </button>
                    </div>
                </div>

                <!-- Unique visitors per period; the darker part is visitors who logged in. -->
                <div class="mt-5 flex h-40 items-end gap-1" role="img" aria-label="Visitors per period">
                    <div
                        v-for="row in chartRows"
                        :key="row.date ?? row.week_start"
                        class="group relative flex h-full min-w-0 flex-1 flex-col justify-end"
                        :title="`${periodLabel(row)}: ${row.visitors} visitors, ${row.logged_in} logged in`"
                    >
                        <div class="bg-amber/30 flex flex-col justify-end rounded-t" :style="{ height: `${(row.visitors / chartMax) * 100}%` }">
                            <div
                                class="bg-amber h-full rounded-t"
                                :style="{ height: row.visitors ? `${(row.logged_in / row.visitors) * 100}%` : '0' }"
                            />
                        </div>
                    </div>
                </div>
                <div class="mt-2 flex gap-4 text-xs text-muted">
                    <span class="flex items-center gap-1.5"><span class="bg-amber/30 h-2.5 w-2.5 rounded-sm" /> Visitors</span>
                    <span class="flex items-center gap-1.5"><span class="bg-amber h-2.5 w-2.5 rounded-sm" /> Logged in</span>
                </div>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-muted">
                                <th class="py-2 font-medium">{{ view === 'daily' ? 'Day' : 'Week (Mon–Sun)' }}</th>
                                <th v-for="col in COLUMNS" :key="col.key" class="py-2 text-right font-medium">{{ col.label }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.date ?? row.week_start" class="border-t border-border text-body">
                                <td class="py-2 whitespace-nowrap">{{ periodLabel(row) }}</td>
                                <td v-for="col in COLUMNS" :key="col.key" class="py-2 text-right tabular-nums">
                                    {{ row[col.key].toLocaleString() }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <h2 class="text-base font-semibold text-body">By source</h2>
                <p class="mt-1 text-xs text-muted">Each sign-up is credited to the first ad source that person's browser arrived from.</p>
                <p v-if="data.sources.length === 0" class="mt-4 text-sm text-muted">No visits in this range.</p>
                <div v-else class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-muted">
                                <th class="py-2 font-medium">Source</th>
                                <th class="py-2 text-right font-medium">Page loads</th>
                                <th class="py-2 text-right font-medium">Visitors</th>
                                <th class="py-2 text-right font-medium">Logged in</th>
                                <th class="py-2 text-right font-medium">Login rate</th>
                                <th class="py-2 text-right font-medium">Sign-ups</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in data.sources" :key="row.source" class="border-t border-border text-body">
                                <td class="py-2 capitalize">{{ row.source }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.loads.toLocaleString() }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.visitors.toLocaleString() }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.logged_in.toLocaleString() }}</td>
                                <td class="py-2 text-right tabular-nums">{{ percent(row.logged_in, row.visitors) }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.signups.toLocaleString() }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>
</template>
