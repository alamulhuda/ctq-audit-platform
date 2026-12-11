<script setup>
import { computed, ref, watch } from 'vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
    RangeCalendarCell,
    RangeCalendarCellTrigger,
    RangeCalendarGrid,
    RangeCalendarGridBody,
    RangeCalendarGridHead,
    RangeCalendarGridRow,
    RangeCalendarHeadCell,
    RangeCalendarHeader,
    RangeCalendarHeading,
    RangeCalendarNext,
    RangeCalendarPrev,
    RangeCalendarRoot,
} from 'reka-ui';
import { CalendarDate, getLocalTimeZone, parseDate, today } from '@internationalized/date';
import { Calendar as CalendarIcon, ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import Button from '@/Components/ui/Button.vue';
import { cn } from '@/lib/utils';

const from = defineModel('from', { type: String, default: '' });
const to = defineModel('to', { type: String, default: '' });

const props = defineProps({
    placeholder: { type: String, default: 'Pilih rentang tanggal' },
    clearable: { type: Boolean, default: true },
    class: { type: String, default: '' },
});

const emit = defineEmits(['change']);

const open = ref(false);

function safeParse(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return undefined;
    try {
        return parseDate(str);
    } catch {
        return undefined;
    }
}

const range = ref({
    start: safeParse(from.value),
    end: safeParse(to.value),
});

watch([from, to], ([nextFrom, nextTo]) => {
    range.value = {
        start: safeParse(nextFrom),
        end: safeParse(nextTo),
    };
});

function handleRangeUpdate(val) {
    range.value = val;
    if (val?.start && val?.end) {
        from.value = val.start.toString();
        to.value = val.end.toString();
        emit('change', { from: from.value, to: to.value });
        open.value = false;
    }
}

function applyPreset(days) {
    const end = today(getLocalTimeZone());
    const start = end.subtract({ days: days - 1 });
    handleRangeUpdate({ start, end });
}

function applyThisMonth() {
    const now = today(getLocalTimeZone());
    const start = new CalendarDate(now.year, now.month, 1);
    handleRangeUpdate({ start, end: now });
}

function clearRange() {
    range.value = { start: undefined, end: undefined };
    from.value = '';
    to.value = '';
    emit('change', { from: '', to: '' });
    open.value = false;
}

const formatter = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

function formatIso(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const [y, m, d] = iso.split('-').map(Number);
    return formatter.format(new Date(y, m - 1, d));
}

const labelText = computed(() => {
    if (from.value && to.value) {
        return `${formatIso(from.value)} – ${formatIso(to.value)}`;
    }
    if (from.value) {
        return `Mulai ${formatIso(from.value)}`;
    }
    if (to.value) {
        return `Sampai ${formatIso(to.value)}`;
    }
    return props.placeholder;
});
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                :class="
                    cn(
                        'flex h-9 w-full items-center justify-between gap-2 whitespace-nowrap rounded-md border border-input bg-transparent px-3 py-2 text-left text-sm shadow-sm transition-colors hover:bg-accent/60 focus:outline-none focus:ring-1 focus:ring-ring dark:bg-input/30',
                        from || to ? 'text-foreground' : 'text-muted-foreground',
                        props.class,
                    )
                "
            >
                <span class="flex min-w-0 items-center gap-2">
                    <CalendarIcon class="size-4 shrink-0 text-muted-foreground" />
                    <span class="truncate">{{ labelText }}</span>
                </span>
                <X
                    v-if="clearable && (from || to)"
                    class="size-3.5 shrink-0 text-muted-foreground hover:text-foreground"
                    @click.stop="clearRange"
                />
            </button>
        </PopoverTrigger>

        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="6"
                class="z-[60] w-auto rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-lg data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95"
            >
                <!-- Quick presets -->
                <div class="mb-3 flex flex-wrap items-center justify-between gap-1.5 border-b border-border pb-2.5">
                    <div class="flex flex-wrap gap-1">
                        <button
                            type="button"
                            class="rounded-md border border-border bg-card px-2 py-1 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
                            @click="applyPreset(7)"
                        >
                            7 Hari
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-border bg-card px-2 py-1 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
                            @click="applyPreset(14)"
                        >
                            14 Hari
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-border bg-card px-2 py-1 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
                            @click="applyPreset(30)"
                        >
                            30 Hari
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-border bg-card px-2 py-1 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
                            @click="applyThisMonth"
                        >
                            Bulan Ini
                        </button>
                    </div>
                    <Button v-if="clearable && (from || to)" variant="ghost" size="sm" class="h-7 px-2 text-xs" @click="clearRange">
                        Reset
                    </Button>
                </div>

                <RangeCalendarRoot
                    v-slot="{ grid, weekDays }"
                    :model-value="range"
                    :number-of-months="2"
                    locale="id-ID"
                    @update:model-value="handleRangeUpdate"
                >
                    <RangeCalendarHeader class="relative flex items-center justify-between pt-0.5">
                        <RangeCalendarPrev
                            class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-transparent text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronLeft class="size-4" />
                        </RangeCalendarPrev>
                        <RangeCalendarHeading class="text-sm font-medium text-foreground" />
                        <RangeCalendarNext
                            class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-transparent text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronRight class="size-4" />
                        </RangeCalendarNext>
                    </RangeCalendarHeader>

                    <div class="mt-3 flex flex-col gap-4 sm:flex-row">
                        <RangeCalendarGrid v-for="month in grid" :key="month.value.toString()" class="border-collapse space-y-1">
                            <RangeCalendarGridHead>
                                <RangeCalendarGridRow class="flex">
                                    <RangeCalendarHeadCell
                                        v-for="day in weekDays"
                                        :key="day"
                                        class="w-8 rounded-md text-center text-[11px] font-medium text-muted-foreground"
                                    >
                                        {{ day }}
                                    </RangeCalendarHeadCell>
                                </RangeCalendarGridRow>
                            </RangeCalendarGridHead>
                            <RangeCalendarGridBody>
                                <RangeCalendarGridRow
                                    v-for="(weekDates, idx) in month.rows"
                                    :key="`${month.value}-${idx}`"
                                    class="mt-1 flex w-full"
                                >
                                    <RangeCalendarCell
                                        v-for="weekDate in weekDates"
                                        :key="weekDate.toString()"
                                        :date="weekDate"
                                        class="relative p-0 text-center text-xs focus-within:relative focus-within:z-20"
                                    >
                                        <RangeCalendarCellTrigger
                                            :day="weekDate"
                                            :month="month.value"
                                            class="inline-flex size-8 items-center justify-center rounded-md p-0 text-xs font-normal text-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus:outline-none focus:ring-1 focus:ring-ring data-[outside-view]:text-muted-foreground/40 data-[disabled]:opacity-40 data-[highlighted]:bg-primary/15 data-[selected]:bg-primary/15 data-[selected]:text-foreground data-[selection-start]:bg-primary data-[selection-start]:font-semibold data-[selection-start]:text-primary-foreground data-[selection-end]:bg-primary data-[selection-end]:font-semibold data-[selection-end]:text-primary-foreground"
                                        />
                                    </RangeCalendarCell>
                                </RangeCalendarGridRow>
                            </RangeCalendarGridBody>
                        </RangeCalendarGrid>
                    </div>
                </RangeCalendarRoot>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
