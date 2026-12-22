<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import carShot from '@/../images/landing/car.png';
import targetsShot from '@/../images/landing/targets.png';
import todayShot from '@/../images/landing/today.png';
import weightShot from '@/../images/landing/weight.png';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const page = usePage();
const signedIn = computed(() => page.props.auth.user !== null);
const locale = computed(() => page.props.locale as string);
const year = new Date().getFullYear();

// Language names are shown in their own language, so they are not translated.
const languages = [
    { code: 'en', name: 'English', short: 'EN' },
    { code: 'ms', name: 'Bahasa Melayu', short: 'BM' },
] as const;

/**
 * Guests pick a language here. The locale cookie is read by the SetLocale middleware (signed-in users use their
 * saved setting instead), and a partial reload of the shared locale prop switches the page without a full load.
 */
function setLocale(code: string) {
    document.cookie = `locale=${code}; path=/; max-age=31536000; samesite=lax`;
    router.reload({ only: ['locale'] });
}

const features = [
    {
        title: 'See where your weight is heading',
        body: 'Enter one weight a day. A 7-day average smooths out the daily ups and downs, and the chart shows your goal line over one month, three months, a year or all time.',
        image: weightShot,
        alt: 'The weight page on a phone, with a trend line falling towards the goal',
    },
    {
        title: 'Know your targets for today',
        body: 'From your height, age, activity and goal, Life3000 works out how many calories, and how much protein, carbs and fat, to aim for each day. You can change any target by hand.',
        image: targetsShot,
        alt: 'Setting height, birth date, activity level and goal on a phone',
    },
    {
        title: 'Service the car on time',
        body: 'Record the odometer and each workshop visit. Life3000 knows the usual intervals for engine oil, brake fluid, spark plugs and more, and estimates the due date from how far you drive. Costs are kept in ringgit.',
        image: carShot,
        alt: 'A car page on a phone, with services due listed most urgent first',
    },
] as const;

const comingNext = [
    'Describe a meal or take a photo of it, and get its calories and macros.',
    'Take a photo of a workshop receipt to create the service record.',
    'Ask questions about your own history.',
] as const;
</script>

<template>
    <Head :title="$t('Weight, daily targets and car service')">
        <meta
            name="description"
            :content="
                $t(
                    'Log your weight, see your daily calorie and macro targets, and know when your car is due for a service. English and Bahasa Melayu.',
                )
            "
        />
    </Head>

    <div class="min-h-svh bg-background text-foreground">
        <a
            href="#main"
            class="sr-only rounded-md bg-background px-4 py-2 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:ring-2 focus:ring-ring"
        >
            {{ $t('Skip to content') }}
        </a>

        <header
            class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-5 py-4 sm:px-8"
        >
            <Link
                :href="signedIn ? dashboard() : '/'"
                class="flex min-h-11 items-center gap-2.5 rounded-md text-lg font-semibold tracking-tight focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <AppLogoIcon class="size-8" />
                Life3000
            </Link>

            <nav
                :aria-label="$t('Account')"
                class="flex flex-wrap items-center gap-2"
            >
                <div
                    v-if="!signedIn"
                    role="group"
                    :aria-label="$t('Language')"
                    class="flex rounded-md border border-border p-0.5 text-sm"
                >
                    <button
                        v-for="language in languages"
                        :key="language.code"
                        type="button"
                        :lang="language.code"
                        :aria-pressed="locale === language.code"
                        class="min-h-10 rounded px-2.5 text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:bg-muted aria-pressed:font-medium aria-pressed:text-foreground"
                        @click="setLocale(language.code)"
                    >
                        <span aria-hidden="true" class="sm:hidden">{{
                            language.short
                        }}</span>
                        <span class="max-sm:sr-only">{{ language.name }}</span>
                    </button>
                </div>

                <Button v-if="signedIn" as-child>
                    <Link :href="dashboard()">{{ $t('Open Life3000') }}</Link>
                </Button>
                <template v-else>
                    <!-- On phones the hero buttons do this job, so the header keeps to one row. -->
                    <Button as-child variant="ghost" class="max-sm:hidden">
                        <Link :href="login()">{{ $t('Log in') }}</Link>
                    </Button>
                    <Button
                        as-child
                        class="bg-[#0F766E] text-white hover:bg-[#115E59] max-sm:hidden dark:bg-[#14B8A6] dark:text-[#042F2E] dark:hover:bg-[#2DD4BF]"
                    >
                        <Link :href="register()">{{
                            $t('Create account')
                        }}</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main id="main">
            <!-- Hero: the logo's trend line, drawn once across the band under the hero, where nothing covers it. -->
            <section class="relative overflow-hidden">
                <svg
                    class="pointer-events-none absolute inset-x-0 bottom-4 h-24 w-full text-[#99F6E4] dark:text-[#115E59]"
                    viewBox="0 0 1200 160"
                    preserveAspectRatio="none"
                    fill="none"
                    aria-hidden="true"
                >
                    <path
                        class="trend-line"
                        d="M0 96H430L500 30L580 150L640 62H1200"
                        stroke="currentColor"
                        stroke-width="10"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        pathLength="1"
                    />
                </svg>

                <div
                    class="relative mx-auto grid max-w-6xl items-center gap-12 px-5 pt-10 pb-32 sm:px-8 md:grid-cols-[1.25fr_1fr] md:pt-16 md:pb-36"
                >
                    <div>
                        <h1
                            class="max-w-[16ch] text-[2.5rem] leading-[1.05] font-semibold tracking-[-0.03em] text-balance sm:text-6xl"
                        >
                            {{
                                $t(
                                    "Your weight, your daily targets and your car's next service, in one app.",
                                )
                            }}
                        </h1>
                        <p
                            class="mt-6 max-w-[52ch] text-lg leading-relaxed text-muted-foreground"
                        >
                            {{
                                $t(
                                    'Log a number in a few seconds. Life3000 shows the trend, works out what to eat each day, and tells you when the car is due, by kilometres or by date.',
                                )
                            }}
                        </p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <Button
                                v-if="signedIn"
                                as-child
                                size="lg"
                                class="h-12 bg-[#0F766E] px-6 text-base text-white hover:bg-[#115E59] dark:bg-[#14B8A6] dark:text-[#042F2E] dark:hover:bg-[#2DD4BF]"
                            >
                                <Link :href="dashboard()">{{
                                    $t('Open Life3000')
                                }}</Link>
                            </Button>
                            <template v-else>
                                <Button
                                    as-child
                                    size="lg"
                                    class="h-12 bg-[#0F766E] px-6 text-base text-white hover:bg-[#115E59] dark:bg-[#14B8A6] dark:text-[#042F2E] dark:hover:bg-[#2DD4BF]"
                                >
                                    <Link :href="register()">{{
                                        $t('Create account')
                                    }}</Link>
                                </Button>
                                <Button
                                    as-child
                                    size="lg"
                                    variant="outline"
                                    class="h-12 bg-background px-6 text-base"
                                >
                                    <Link :href="login()">{{
                                        $t('Log in')
                                    }}</Link>
                                </Button>
                            </template>
                        </div>
                        <p class="mt-5 text-sm text-muted-foreground">
                            {{
                                $t(
                                    'Works in your browser and installs on your phone, in English or Bahasa Melayu.',
                                )
                            }}
                        </p>
                    </div>

                    <div class="flex justify-center md:justify-end">
                        <img
                            :src="todayShot"
                            :alt="
                                $t(
                                    'The Today page on a phone, with daily targets, the latest weight and the next car service',
                                )
                            "
                            width="390"
                            height="844"
                            class="w-60 rounded-[2rem] border-[6px] border-neutral-900 bg-white shadow-xl sm:w-64 dark:border-neutral-700"
                        />
                    </div>
                </div>
            </section>

            <section
                :aria-label="$t('What it does')"
                class="border-t border-border"
            >
                <div
                    class="mx-auto max-w-6xl divide-y divide-border px-5 sm:px-8"
                >
                    <article
                        v-for="(feature, i) in features"
                        :key="feature.title"
                        class="grid items-center gap-10 py-16 md:grid-cols-2 md:gap-16 md:py-20"
                    >
                        <div :class="i % 2 === 1 ? 'md:order-2' : ''">
                            <h2
                                class="max-w-[22ch] text-3xl leading-tight font-semibold tracking-[-0.02em] text-balance"
                            >
                                {{ $t(feature.title) }}
                            </h2>
                            <p
                                class="mt-4 max-w-[56ch] text-base leading-relaxed text-muted-foreground"
                            >
                                {{ $t(feature.body) }}
                            </p>
                        </div>
                        <div
                            class="flex justify-center"
                            :class="i % 2 === 1 ? 'md:order-1' : ''"
                        >
                            <img
                                :src="feature.image"
                                :alt="$t(feature.alt)"
                                width="390"
                                height="844"
                                loading="lazy"
                                class="w-52 rounded-[1.75rem] border-[5px] border-neutral-900 bg-white shadow-lg sm:w-56 dark:border-neutral-700"
                            />
                        </div>
                    </article>
                </div>
            </section>

            <section class="bg-muted/60">
                <div
                    class="mx-auto grid max-w-6xl gap-12 px-5 py-16 sm:px-8 md:grid-cols-2 md:py-20"
                >
                    <div>
                        <h2 class="text-2xl font-semibold tracking-[-0.02em]">
                            {{ $t('Coming next: less typing') }}
                        </h2>
                        <ul class="mt-5 space-y-3">
                            <li
                                v-for="item in comingNext"
                                :key="item"
                                class="flex gap-3 leading-relaxed"
                            >
                                <span
                                    class="mt-2.5 h-0.5 w-4 shrink-0 bg-[#0F766E] dark:bg-[#2DD4BF]"
                                    aria-hidden="true"
                                />
                                {{ $t(item) }}
                            </li>
                        </ul>
                        <p
                            class="mt-5 max-w-[52ch] text-sm text-muted-foreground"
                        >
                            {{
                                $t(
                                    'The assistant only fills in a draft. Nothing is saved until you check it and confirm.',
                                )
                            }}
                        </p>
                    </div>

                    <div>
                        <h2 class="text-2xl font-semibold tracking-[-0.02em]">
                            {{ $t('Put it on your home screen') }}
                        </h2>
                        <div class="mt-5 grid gap-8 sm:grid-cols-2">
                            <div>
                                <h3 class="font-medium">
                                    {{ $t('iPhone, in Safari') }}
                                </h3>
                                <ol
                                    class="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground marker:text-foreground"
                                >
                                    <li>{{ $t('Open this page.') }}</li>
                                    <li>{{ $t('Tap Share.') }}</li>
                                    <li>{{ $t('Tap Add to Home Screen.') }}</li>
                                </ol>
                            </div>
                            <div>
                                <h3 class="font-medium">
                                    {{ $t('Android, in Chrome') }}
                                </h3>
                                <ol
                                    class="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground marker:text-foreground"
                                >
                                    <li>{{ $t('Open this page.') }}</li>
                                    <li>{{ $t('Tap the menu.') }}</li>
                                    <li>{{ $t('Tap Install app.') }}</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer
            class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 py-8 text-sm text-muted-foreground sm:px-8"
        >
            <p>© {{ year }} Life3000</p>
            <Link
                v-if="!signedIn"
                :href="register()"
                class="rounded-sm font-medium text-foreground underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                {{ $t('Create account') }}
            </Link>
        </footer>
    </div>
</template>

<style scoped>
/* The one orchestrated moment: the trend line draws itself once. Without motion it is simply there. */
@media (prefers-reduced-motion: no-preference) {
    .trend-line {
        stroke-dasharray: 1;
        stroke-dashoffset: 1;
        animation: draw-line 1.6s cubic-bezier(0.65, 0, 0.35, 1) 0.2s forwards;
    }
}

@keyframes draw-line {
    to {
        stroke-dashoffset: 0;
    }
}
</style>
