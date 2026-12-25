import type { Paginated } from './pagination';

export type { Paginated };

/** How close a tracked service is to being due (App\Modules\Vehicles\Enums\ServiceStatus). */
export type ServiceStatus = 'overdue' | 'due_soon' | 'ok' | 'unknown';

/** As serialised by App\Modules\Vehicles\Data\UpcomingServiceData. Dates are Y-m-d. */
export type UpcomingService = {
    serviceTypeId: number;
    name: string;
    intervalKm: number | null;
    intervalMonths: number | null;
    lastServicedOn: string | null;
    lastKm: number | null;
    dueKm: number | null;
    dueOn: string | null;
    estimatedOn: string | null;
    /** Negative when overdue. */
    remainingKm: number | null;
    /** Negative when overdue. */
    daysLeft: number | null;
    status: ServiceStatus;
    dueBy: 'km' | 'date' | null;
};

/** Where a car's road tax stands (App\Modules\Vehicles\Enums\RoadTaxStatus). */
export type RoadTaxStatus = 'not_set' | 'valid' | 'expiring_soon' | 'expired';

/** As serialised by App\Modules\Vehicles\Data\RoadTaxData. */
export type RoadTax = {
    /** Y-m-d. */
    expiresOn: string | null;
    status: RoadTaxStatus;
    /** Whole days from the user's today; negative when expired. */
    daysLeft: number | null;
};

/** As serialised by App\Modules\Vehicles\Data\VehicleData. */
export type Vehicle = {
    id: number;
    name: string;
    make: string | null;
    model: string | null;
    year: number | null;
    plate: string | null;
    currentKm: number;
    kmPerDay: number | null;
    status: ServiceStatus;
    next: UpcomingService | null;
    roadTax: RoadTax;
};

/** As serialised by App\Modules\Vehicles\Data\OdometerReadingData. */
export type OdometerReading = { id: number; readOn: string; km: number };

/** As serialised by App\Modules\Vehicles\Data\ServiceTypeData. */
export type ServiceType = {
    id: number;
    name: string;
    /** Catalogue key (e.g. engine_oil); null for the user's own type. */
    key: string | null;
    isCustom: boolean;
    defaultIntervalKm: number | null;
    defaultIntervalMonths: number | null;
};

/** As serialised by App\Modules\Vehicles\Data\ServiceRecordItemData. */
export type ServiceRecordItem = {
    serviceTypeId: number;
    name: string;
    cost: number | null;
    notes: string | null;
};

/** As serialised by App\Modules\Vehicles\Data\ServiceRecordData. */
export type ServiceRecord = {
    id: number;
    servicedOn: string;
    odometerKm: number;
    workshop: string | null;
    totalCost: number | null;
    notes: string | null;
    source: 'manual' | 'receipt_ai';
    /** A receipt photo is stored for it. */
    hasReceipt: boolean;
    items: ServiceRecordItem[];
};

/** As serialised by App\Modules\Vehicles\Data\NextVehicleService (Today). */
export type NextVehicleService = {
    vehicleId: number;
    vehicleName: string;
    service: UpcomingService;
};
