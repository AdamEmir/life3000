# Vehicles

Track your cars' servicing and see what is due next. Module: `app/Modules/Vehicles`; pages:
`resources/js/pages/vehicles/Index.vue` and `Show.vue`; components: `resources/js/components/vehicles/`.

## What it does

- **Cars:** add a car with a name and the current odometer; make, model, year and plate are optional and sit behind
  "More". The plate is stored in upper case with single spaces (`wxy  1234` → `WXY 1234`). Each car can be edited, and
  deleting one (after a confirmation) removes its readings, schedules and service history.
- **Odometer:** a quick update on the car page. Thousands separators are accepted (`45,000`, `45.000`, `45 000`).
  Logging again on the same day replaces that day's reading. The last 20 readings are listed under
  "Odometer history", each one deletable.
- **What is due:** every tracked service, most urgent first, with a status badge (text and colour):
  **Overdue**, **Due soon**, **OK** or **No record yet**. A due line reads, for example, "in 500 km · about 1 Jan 2027",
  "by 10 Jan 2027 · 8,000 km left" or "200 km over · 12 days late". Rows with no record show their interval and a
  "Log last service" button, which opens the service form with that service checked.
- **Service history:** each visit records the date, odometer, the services done (each with an optional cost), the
  workshop, a total and notes. Ringgit amounts are read as people type them (`RM 1,250.50`, `180,50`, `rm 99`);
  more than 2 decimal places is refused rather than rounded. Without a total, the sum of the item costs is shown.
  Visits are listed 20 to a page; tap one to edit it, or use the bin to delete it after a confirmation.
- **Scan receipt:** with an AI provider configured, "Scan receipt" (beside "Log service") takes a photo of a workshop
  receipt and opens the service sheet filled in from it: date (else today), km, workshop, total, notes, and the services
  whose catalogue `key` matches a line, each with its cost ("Show all services" opens when one is not tracked). Lines
  that match no catalogue service go into the notes ("Also on the receipt: …"). The user checks it under the banner
  "Read from your receipt: check it, then save."; a field the receipt did not give stays as it was, and the km stays
  required. Save posts `draft_id`; the record gets `source = receipt_ai` and keeps the photo (`receipt_path`), which
  the history offers as "View receipt" (a new tab, owner only, private and never cached). See [AI logging](llm.md).
- **Receipt files:** "Scan receipt" opens the phone's chooser (camera, photos or files) and takes any common photo
  (JPEG, PNG, WEBP, GIF, BMP, AVIF, HEIC/HEIF; TIFF where the browser reads it) or a PDF (its first 3 pages); the
  browser turns it into one JPEG (long side up to 2000 px, under 5 MB) before upload (`lib/prepareUpload.ts`).
- **Schedule:** under "Manage schedule", change each service's interval (km, months or both), stop tracking a
  service (its history stays), track another service (its default interval is filled in, and you can change it), and add or delete your own service types.
- **Car list:** each car shows its current km, its most urgent status and its next service.
- **Today:** a "Next car service" card shows the most urgent service across all cars, linking to that car.

## The next-due rule

`Services/NextServiceCalculator` works on plain values: the interval, the last time the service was done, the car's
odometer trend, and the user's today.

```
dueKm       = last km + interval km
dueOn       = last date + interval months      (no overflow: 31 Aug + 6 months = 28 Feb)
remainingKm = dueKm − current km               (negative when past it)
daysLeft    = days from today to dueOn         (negative when past it)
estimatedOn = today + ceil(remainingKm / km per day), while the km limit is ahead and km/day is known
status      = Overdue   if remainingKm < 0 or daysLeft < 0
              Due soon  if remainingKm ≤ 1,000 or daysLeft ≤ 30
              OK        otherwise
              No record yet when the service was never logged
dueBy       = whichever of dueOn and estimatedOn comes first ('date' on a tie)
```

`Services/OdometerStats` gives the current km (the newest point; on a day with two, the higher one) and the average
km per day over the last 365 days. A history shorter than 7 days, or no movement, gives no average and so no
estimated date. Points come from odometer readings **and** service-record km.

`Services/UpcomingServices` maps a car's loaded relations onto those services, sorts the services (status, then the
earlier of `dueOn` / `estimatedOn`, then name) and picks the most urgent service for the car list and Today.

## Business rules

- **Odometer history must be in order.** `Rules/FitsOdometerHistory` refuses a value lower than any earlier point or
  higher than any later one, naming the point and its date as the pages show it in the user's language: "Must be at
  least 50,000 km: that was recorded on Dec 1, 2026." ("… pada 1 Dis 2026." in Malay). Points on the same day of the
  same kind are skipped (a same-day reading is replaced), and an edited record is not compared with itself. A reading
  and a service on the same day must be within 1,000 km of each other: "Must be close to 45,000 km: that was recorded
  on Dec 22, 2026."
- **One service record per car per day** (`unique(vehicle_id, serviced_on)`). A double-tapped Save cannot create two;
  a second visit that day is added to the existing record. A record is never replaced silently.
- **Services are picked from the catalogue or your own types.** Another user's type id is refused (422). Your own
  types can be deleted only while no service record uses them. A new type may not repeat, ignoring case, a catalogue
  name (in English or in your language) or one of your own types: "This service is already in the list."
- **New services are tracked automatically.** Saving a record with a service the car does not track adds a schedule
  with that type's default interval. Types without a default interval are not tracked.
- **Ownership.** Every query starts at `$request->user()->vehicles()` (or `serviceTypes()` for your own types);
  another user's car, reading, record or type is a 404, as is a record reached through the wrong car.
- Dates are the user's own days (`users.timezone`), and may not be in the future.

## Service catalogue

Seeded by the `service_types` migration, so every environment has it. Names are English translation keys (Malay in
`lang/ms.json`). ✓ = tracked by default on a new car.

| Key               | Name             | Every (km) | Every (months) | Default |
| ----------------- | ---------------- | ---------- | -------------- | ------- |
| `engine_oil`      | Engine oil       | 10,000     | 6              | ✓       |
| `oil_filter`      | Oil filter       | 10,000     | 6              | ✓       |
| `air_filter`      | Air filter       | 20,000     | 12             | ✓       |
| `cabin_filter`    | Cabin air filter | 20,000     | 12             |         |
| `tyre_rotation`   | Tyre rotation    | 10,000     | 6              | ✓       |
| `wheel_alignment` | Wheel alignment  | 10,000     | 12             |         |
| `brake_pads`      | Brake pads       | 30,000     | 24             |         |
| `brake_fluid`     | Brake fluid      | –          | 24             |         |
| `battery`         | Battery          | –          | 24             | ✓       |
| `aircond`         | Aircond service  | –          | 12             |         |
| `spark_plugs`     | Spark plugs      | 40,000     | 36             |         |
| `gearbox_oil`     | Gearbox oil      | 40,000     | 24             |         |
| `coolant`         | Coolant          | 40,000     | 24             |         |
| `timing_belt`     | Timing belt      | 100,000    | 60             |         |

## Data

| Table                       | Notes                                                                                                    |
| --------------------------- | -------------------------------------------------------------------------------------------------------- |
| `vehicles`                  | `user_id` (cascade), name, make, model, year, plate. No odometer column (see below).                     |
| `odometer_readings`         | `vehicle_id` (cascade), `read_on`, `km`; unique per car per day                                          |
| `service_types`             | `user_id` null for the catalogue, `key`, `name`, default intervals, `tracked_by_default`                 |
| `vehicle_service_schedules` | `vehicle_id`, `service_type_id`, `interval_km`, `interval_months`; unique per car and type               |
| `service_records`           | `vehicle_id`, `serviced_on`, `odometer_km`, workshop, `total_cost`, notes, `receipt_path` (M5), `source` |
| `service_record_items`      | `service_record_id` (cascade), `service_type_id` (restrict), cost, notes                                 |

## Design decisions (differences from the product design)

1. **No `vehicles.current_odometer_km`.** The current km is derived from readings and service-record km, so deleting
   a reading or a record can never leave a stale number.
2. **`service_types` holds both the catalogue and user types** (`user_id` null = catalogue), with a `key` and a
   `tracked_by_default` flag.
3. **One service record per car per day**, as above.
4. **A schedule holds its own intervals**, copied from the type's defaults when created; editing it is the per-car
   override.
5. **A service with no history is "No record yet"**, rather than guessing a due date from the car's first reading.

## Routes

| Method | Path                                           | Name                         |
| ------ | ---------------------------------------------- | ---------------------------- |
| GET    | `/vehicles`                                    | `vehicles.index`             |
| POST   | `/vehicles`                                    | `vehicles.store`             |
| GET    | `/vehicles/{vehicle}`                          | `vehicles.show`              |
| PUT    | `/vehicles/{vehicle}`                          | `vehicles.update`            |
| DELETE | `/vehicles/{vehicle}`                          | `vehicles.destroy`           |
| POST   | `/vehicles/{vehicle}/odometer`                 | `vehicles.odometer.store`    |
| DELETE | `/vehicles/{vehicle}/odometer/{reading}`       | `vehicles.odometer.destroy`  |
| POST   | `/vehicles/{vehicle}/records`                  | `vehicles.records.store`     |
| PUT    | `/vehicles/{vehicle}/records/{record}`         | `vehicles.records.update`    |
| DELETE | `/vehicles/{vehicle}/records/{record}`         | `vehicles.records.destroy`   |
| PUT    | `/vehicles/{vehicle}/schedules/{type}`         | `vehicles.schedules.update`  |
| DELETE | `/vehicles/{vehicle}/schedules/{type}`         | `vehicles.schedules.destroy` |
| POST   | `/vehicles/{vehicle}/receipts`                 | `vehicles.receipts.store`    |
| GET    | `/vehicles/{vehicle}/records/{record}/receipt` | `vehicles.records.receipt`   |
| POST   | `/service-types`                               | `service-types.store`        |
| DELETE | `/service-types/{type}`                        | `service-types.destroy`      |

## Tests

- Unit: `tests/Unit/Vehicles/NextServiceCalculatorTest.php` (km first, date first, OK, overdue by km and by date,
  the 1,000 km / 30 day edges, month ends, km-only and months-only intervals, no history, parked car),
  `OdometerStatsTest.php`, `ServiceStatusTest.php`, `UpcomingServicesTest.php` (which record counts as the last
  service).
- Feature: `tests/Feature/Vehicles/` covers cars, odometer readings, service records, schedules, custom types and
  the catalogue, including "another user's … → 404" for every route; `tests/Feature/DashboardTest.php` covers the
  Today card.

## Service reminders (M6)

`ServiceDueReminders` (`app/Modules/Vehicles/Reminders`) is a reminder source: it pushes once when a service becomes
due soon and once if it becomes overdue, using the same status as the Car page. Logging the service moves the due date
and km, which re-arms the reminder. On by default; sent between 09:00 and 21:00 local time. See
[Reminders](reminders.md).
