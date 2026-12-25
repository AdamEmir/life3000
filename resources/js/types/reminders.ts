/** An event fires on a due state (e.g. a service due); a nudge comes at the user's chosen time of day. */
export type ReminderKind = 'event' | 'nudge';

/** As serialised by App\Modules\Reminders\Data\ReminderPreferenceData. */
export type ReminderPreference = {
    type: string;
    label: string;
    description: string;
    kind: ReminderKind;
    enabled: boolean;
    /** 'HH:MM' local time for nudges; null for events. */
    time: string | null;
};

/** As serialised by App\Modules\Reminders\Data\PushDeviceData. Never carries the endpoint or keys. */
export type PushDevice = {
    id: number;
    label: string;
    /** sha256 hex of the endpoint, to recognise this browser's own device. */
    endpointHash: string;
    /** Y-m-d in the user's time zone. */
    addedOn: string;
};

/** Whether the server can send pushes, and the VAPID public key the browser subscribes with. */
export type PushSettings = {
    available: boolean;
    publicKey: string | null;
};

/** As serialised by App\Modules\Reminders\Data\QuietHoursData; both null = quiet hours off. */
export type QuietHours = { from: string | null; until: string | null };

/** As serialised by App\Modules\Reminders\Data\InboxItemData. */
export type InboxItem = {
    id: string;
    type: string;
    title: string;
    body: string;
    /** A same-site path, or null (no link). */
    url: string | null;
    unread: boolean;
    /** Y-m-d in the user's time zone. */
    localDate: string;
    /** HH:MM in the user's time zone. */
    localTime: string;
    today: boolean;
};
