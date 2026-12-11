<script setup>
import { computed, ref, watch } from 'vue';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNext,
    CalendarPrev,
    CalendarRoot,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { getLocalTimeZone, parseDate, today } from '@internationalized/date';
import { Calendar as CalendarIcon, ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import Button from '@/Components/ui/Button.vue';
import { cn } from '@/lib/utils';

const modelValue = defineModel({ type: String, default: '' });

const props = defineProps({
    id: { type: String, default: undefined },
    placeholder: { type: String, default: 'Pilih tanggal' },
    min: { type: String, default: '' },
    max: { type: String, default: '' },
    clearable: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    iconOnly: { type: Boolean, default: false },
    ariaLabel: { type: String, default: undefined },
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

const selectedDate = ref(safeParse(modelValue.value));

watch(modelValue, (next) => {
    selectedDate.value = safeParse(next);
});

const minDate = computed(() => safeParse(props.min));
const maxDate = computed(() => safeParse(props.max));

function handleSelect(val) {
    selectedDate.value = val;
    const iso = val ? val.toString() : '';
    modelValue.value = iso;
    emit('change', iso);
    open.value = false;
}

function selectToday() {
    handleSelect(today(getLocalTimeZone()));
}

function clearDate() {
    selectedDate.value = undefined;
    modelValue.value = '';
    emit('change', '');
    open.value = false;
}

const formatter = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

const labelText = computed(() => {
    if (!modelValue.value || !/^\d{4}-\d{2}-\d{2}$/.test(modelValue.value)) {
        return props.placeholder;
    }
    const [y, m, d] = modelValue.value.split('-').map(Number);
    return formatter.format(new Date(y, m - 1, d));
});
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <button
                :id="id"
                type="button"
                :disabled="disabled"
                :aria-label="ariaLabel || placeholder"
                :class="
                    iconOnly
                        ? cn(
                              'inline-flex items-center justify-center transition-colors focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
                              props.class,
                          )
                        : cn(
                              'flex h-9 w-full items-center justify-between gap-2 whitespace-nowrap rounded-md border border-input bg-transparent px-3 py-2 text-left text-sm shadow-sm transition-colors hover:bg-accent/60 focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30',
                              modelValue ? 'text-foreground' : 'text-muted-foreground',
                              props.class,
                          )
                "
            >
                <template v-if="iconOnly">
                    <CalendarIcon class="size-5" />
                </template>
                <template v-else>
                    <span class="flex min-w-0 items-center gap-2">
                        <CalendarIcon class="size-4 shrink-0 text-muted-foreground" />
                        <span class="truncate">{{ labelText }}</span>
                    </span>
                    <X
                        v-if="clearable && modelValue && !disabled"
                        class="size-3.5 shrink-0 text-muted-foreground hover:text-foreground"
                        @click.stop="clearDate"
                    />
                </template>
            </button>
        </PopoverTrigger>

        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="6"
                class="z-[60] w-auto rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-lg data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95"
            >
                <div class="mb-2.5 flex items-center justify-between gap-2 border-b border-border pb-2">
                    <button
                        type="button"
                        class="rounded-md border border-border bg-card px-2 py-1 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
                        @click="selectToday"
                    >
                        Hari Ini
                    </button>
                    <Button
                        v-if="clearable && modelValue"
                        variant="ghost"
                        size="sm"
                        class="h-7 px-2 text-xs"
                        @click="clearDate"
                    >
                        Reset
                    </Button>
                </div>

                <CalendarRoot
                    v-slot="{ grid, weekDays }"
                    :model-value="selectedDate"
                    :min-value="minDate"
                    :max-value="maxDate"
                    locale="id-ID"
                    @update:model-value="handleSelect"
                >
                    <CalendarHeader class="relative flex items-center justify-between pt-0.5">
                        <CalendarPrev
                            class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-transparent text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronLeft class="size-4" />
                        </CalendarPrev>
                        <CalendarHeading class="text-sm font-medium text-foreground" />
                        <CalendarNext
                            class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-transparent text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronRight class="size-4" />
                        </CalendarNext>
                    </CalendarHeader>

                    <div class="mt-3">
                        <CalendarGrid v-for="month in grid" :key="month.value.toString()" class="border-collapse space-y-1">
                            <CalendarGridHead>
                                <CalendarGridRow class="flex">
                                    <CalendarHeadCell
                                        v-for="day in weekDays"
                                        :key="day"
                                        class="w-8 rounded-md text-center text-[11px] font-medium text-muted-foreground"
                                    >
                                        {{ day }}
                                    </CalendarHeadCell>
                                </CalendarGridRow>
                            </CalendarGridHead>
                            <CalendarGridBody>
                                <CalendarGridRow
                                    v-for="(weekDates, idx) in month.rows"
                                    :key="`${month.value}-${idx}`"
                                    class="mt-1 flex w-full"
                                >
                                    <CalendarCell
                                        v-for="weekDate in weekDates"
                                        :key="weekDate.toString()"
                                        :date="weekDate"
                                        class="relative p-0 text-center text-xs focus-within:relative focus-within:z-20"
                                    >
                                        <CalendarCellTrigger
                                            :day="weekDate"
                                            :month="month.value"
                                            class="inline-flex size-8 items-center justify-center rounded-md p-0 text-xs font-normal text-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus:outline-none focus:ring-1 focus:ring-ring data-[today]:bg-accent/70 data-[today]:font-semibold data-[outside-view]:text-muted-foreground/40 data-[disabled]:opacity-40 data-[selected]:bg-primary data-[selected]:font-semibold data-[selected]:text-primary-foreground data-[selected]:hover:bg-primary"
                                        />
                                    </CalendarCell>
                                </CalendarGridRow>
                            </CalendarGridBody>
                        </CalendarGrid>
                    </div>
                </CalendarRoot>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
