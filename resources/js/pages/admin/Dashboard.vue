<script setup>
import { onMounted, ref } from 'vue'
import api from '../../services/api'
import { ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { useAdminDashboardStore } from '../../stores/adminDashboard'
import { useAdminQuickSetupStore } from '../../stores/adminQuickSetup'
import { useAdminActivityLogStore } from '../../stores/adminActivityLog'

const dashboard = useAdminDashboardStore()
const quickSetup = useAdminQuickSetupStore()
const activityLog = useAdminActivityLogStore()
const loading = ref(true)
const errorMessage = ref('')
const traffic = ref(null)

// Loaded on its own so a failure here never blocks the rest of the dashboard.
// The analytics endpoint defaults to the last 30 days.
async function loadTraffic() {
    try {
        traffic.value = (await api.get('/admin/analytics')).data
    } catch {
        traffic.value = null
    }
}

onMounted(async () => {
    loadTraffic()
    loading.value = true
    try {
        await Promise.all([dashboard.fetchOverview(), quickSetup.fetchChecklist(), activityLog.fetchList({ per_page: 8 })])
    } catch (error) {
        errorMessage.value = error.response?.data?.message ?? 'Something went wrong loading the dashboard.'
    } finally {
        loading.value = false
    }
})

const STAT_GROUPS = [
    {
        key: 'users',
        title: 'Users',
        stats: [
            { key: 'total_students', label: 'Total Students' },
            { key: 'total_tutors', label: 'Total Tutors' },
            { key: 'verified_students', label: 'Verified Students' },
            { key: 'verified_tutors', label: 'Verified Tutors' },
            { key: 'pending_tutor_accounts', label: 'Pending Tutor Accounts' },
        ],
    },
    {
        key: 'subjects',
        title: 'Subjects',
        stats: [
            { key: 'total_subjects', label: 'Total Subjects' },
            { key: 'active_subjects', label: 'Active Subjects' },
            { key: 'inactive_subjects', label: 'Inactive Subjects' },
            { key: 'pending_tutor_subject_requests', label: 'Pending Requests' },
        ],
    },
    {
        key: 'tutoring',
        title: 'Tutoring',
        stats: [
            { key: 'active_tutoring_services', label: 'Active Services' },
            { key: 'total_bookings', label: 'Total Bookings' },
            { key: 'upcoming_sessions', label: 'Upcoming Sessions' },
            { key: 'completed_sessions', label: 'Completed Sessions' },
            { key: 'cancelled_sessions', label: 'Cancelled Sessions' },
        ],
    },
    {
        key: 'self_paced',
        title: 'Self-Paced Courses',
        stats: [
            { key: 'published_courses', label: 'Published Courses' },
            { key: 'draft_courses', label: 'Draft Courses' },
            { key: 'total_enrollments', label: 'Total Enrollments' },
            { key: 'active_learners', label: 'Active Learners' },
            { key: 'completed_courses', label: 'Completed Courses' },
            { key: 'certificates_issued', label: 'Certificates Issued' },
        ],
    },
    {
        key: 'payments',
        title: 'Payments',
        stats: [
            { key: 'total_payments', label: 'Total Payments' },
            { key: 'successful_payments', label: 'Successful' },
            { key: 'failed_payments', label: 'Failed' },
            { key: 'pending_payments', label: 'Pending' },
        ],
    },
]
</script>

<template>
    <div class="p-8">
        <h1 class="text-body text-2xl font-bold">Admin Dashboard</h1>

        <p v-if="errorMessage" class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-600">{{ errorMessage }}</p>

        <div v-if="loading" class="flex justify-center py-24">
            <div class="border-amber h-10 w-10 animate-spin rounded-full border-4 border-t-transparent" />
        </div>

        <template v-else-if="dashboard.overview">
            <section v-if="dashboard.actionRequired.length > 0" class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <h2 class="text-body font-bold">Action Required</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="(alert, index) in dashboard.actionRequired" :key="index">
                        <router-link
                            :to="alert.link"
                            class="flex items-center gap-2 rounded-xl bg-amber-50 px-4 py-2.5 text-sm font-medium text-amber-800 hover:bg-amber-100"
                        >
                            <ExclamationTriangleIcon class="h-5 w-5 shrink-0" />
                            {{ alert.message }}
                        </router-link>
                    </li>
                </ul>
            </section>
            <section v-else class="mt-6 rounded-2xl bg-green-50 p-5 text-sm font-medium text-green-700 shadow-elevated">
                Nothing needs your attention right now.
            </section>

            <section class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <div class="flex items-center justify-between">
                    <h2 class="text-body font-bold">Quick Setup</h2>
                    <router-link to="/admin/quick-setup" class="text-accent text-sm font-semibold">View Checklist</router-link>
                </div>
                <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-card-alt">
                    <div
                        class="bg-amber h-full rounded-full transition-all"
                        :style="{ width: `${(quickSetup.progress.completed / Math.max(quickSetup.progress.total, 1)) * 100}%` }"
                    />
                </div>
                <p class="mt-2 text-sm text-muted">
                    {{ quickSetup.progress.completed }} / {{ quickSetup.progress.total }} completed &middot;
                    {{ quickSetup.progress.required_completed }} / {{ quickSetup.progress.required_total }} required
                </p>
                <p class="mt-2 text-sm font-semibold" :class="quickSetup.progress.ready_for_production ? 'text-green-700' : 'text-amber-700'">
                    {{
                        quickSetup.progress.ready_for_production
                            ? 'Ready for production.'
                            : `${quickSetup.progress.required_total - quickSetup.progress.required_completed} required configuration items need attention.`
                    }}
                </p>
            </section>

            <section v-if="traffic" class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <div class="flex items-center justify-between">
                    <h2 class="text-body font-bold">Where users come from <span class="text-sm font-normal text-muted">· last 30 days</span></h2>
                    <router-link to="/admin/analytics" class="text-accent text-sm font-semibold">View Analytics</router-link>
                </div>
                <p class="mt-1 text-xs text-muted">
                    {{ traffic.totals.visitors.toLocaleString() }} visitors &middot; {{ traffic.totals.signups.toLocaleString() }} sign-ups.
                    Tag ad links with <code>?source=tiktok</code>, <code>?source=facebook</code> or <code>?source=instagram</code>.
                </p>
                <p v-if="traffic.sources.length === 0" class="mt-3 text-sm text-muted">No visits yet.</p>
                <div v-else class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-muted">
                                <th class="py-2 font-medium">Source</th>
                                <th class="py-2 text-right font-medium">Visitors</th>
                                <th class="py-2 text-right font-medium">Sign-ups</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in traffic.sources" :key="row.source" class="border-t border-border text-body">
                                <td class="py-2 capitalize">{{ row.source }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.visitors.toLocaleString() }}</td>
                                <td class="py-2 text-right tabular-nums">{{ row.signups.toLocaleString() }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="mt-6 grid grid-cols-1 gap-5 lg:grid-cols-2">
                <section v-for="group in STAT_GROUPS" :key="group.key" class="rounded-2xl bg-card p-5 shadow-elevated">
                    <h2 class="text-body font-bold">{{ group.title }}</h2>
                    <dl class="mt-3 grid grid-cols-2 gap-4">
                        <div v-for="stat in group.stats" :key="stat.key">
                            <dt class="text-xs text-muted">{{ stat.label }}</dt>
                            <dd class="text-body text-xl font-bold">{{ dashboard.overview[group.key]?.[stat.key] ?? 0 }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section class="mt-6 rounded-2xl bg-card p-5 shadow-elevated">
                <div class="flex items-center justify-between">
                    <h2 class="text-body font-bold">Recent Activity</h2>
                    <router-link to="/admin/activity-log" class="text-accent text-sm font-semibold">View All</router-link>
                </div>
                <p v-if="activityLog.logs.length === 0" class="mt-3 text-sm text-muted">No activity recorded yet.</p>
                <ul v-else class="mt-3 space-y-3">
                    <li v-for="log in activityLog.logs" :key="log.id" class="border-b border-border pb-3 last:border-0 last:pb-0">
                        <p class="text-body text-sm">{{ log.description }}</p>
                        <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-muted">
                            <span v-if="log.actor" class="font-medium text-muted">{{ log.actor.name }}</span>
                            <span>{{ log.created_at.slice(0, 19).replace('T', ' ') }}</span>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
