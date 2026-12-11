# Data Dictionary Report (DDR)

Generated from the SQL Server catalog by `php scripts/gen-data-dictionary.php`. Do not edit by hand.

Each service has its own database. Tables, columns, constraints, views and stored procedures below are exactly what the migrations built.

## Summary

| Service | Database | Tables | Primary keys | Foreign keys | Unique | Defaults | Checks | Views | Stored procedures |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Booking | `booking_db` | 17 | 17 | 12 | 3 | 22 | 19 | 11 | 79 |
| Room Operations | `roomops_db` | 12 | 12 | 5 | 3 | 7 | 10 | 8 | 51 |
| Billing | `billing_db` | 11 | 11 | 4 | 3 | 3 | 13 | 7 | 52 |
| Portal | `portal_db` | 11 | 11 | 2 | 2 | 10 | 5 | 6 | 69 |
| **All** | | **51** | **51** | **23** | **11** | **42** | **47** | **32** | **251** |

## Booking (`booking_db`)

### `allocation`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `reservation_id` | nchar(36) | no |  | primary key, foreign key to reservation.reservation_id |
| `stay_date` | date | no |  | primary key, foreign key to inventory_night.room_type_id, stay_date |
| `room_type_id` | nchar(36) | no |  | foreign key to inventory_night.room_type_id, stay_date |
| `quantity` | tinyint | no |  |  |
| `state` | nvarchar(9) | no |  |  |

Constraints:

- PRIMARY KEY `pk_allocation` (reservation_id, stay_date)
- FOREIGN KEY `fk_alloc_night` (room_type_id, stay_date) references `inventory_night` (room_type_id, stay_date), on delete no action
- FOREIGN KEY `fk_alloc_res` (reservation_id) references `reservation` (reservation_id), on delete no action
- CHECK `ck_alloc_qty` `([quantity]>=(1) AND [quantity]<=(5))`
- CHECK `ck_allocation_state` `([state]=N'RELEASED' OR [state]=N'CONFIRMED' OR [state]=N'HELD')`

### `audit_log`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `audit_id` | bigint | no |  | primary key, identity |
| `at` | datetime2(3) | no |  |  |
| `actor_id` | nvarchar(64) | no |  |  |
| `actor_role` | nvarchar(20) | no |  |  |
| `action` | nvarchar(60) | no |  |  |
| `target_type` | nvarchar(30) | no |  |  |
| `target_id` | nvarchar(64) | no |  |  |
| `detail` | json | yes |  |  |
| `ip` | nvarchar(45) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_audit_log` (audit_id)

### `guest`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `guest_id` | nchar(36) | no |  | primary key |
| `account_id` | nchar(36) | yes |  |  |
| `full_name` | nvarchar(120) | no |  |  |
| `email` | nvarchar(160) | no |  |  |
| `phone` | nvarchar(40) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `merged_into` | nchar(36) | yes |  |  |
| `anonymized_at` | datetime2(0) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_guest` (guest_id)

### `guest_merge`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `merge_id` | nchar(36) | no |  | primary key |
| `kept_guest_id` | nchar(36) | no |  |  |
| `merged_guest_id` | nchar(36) | no |  |  |
| `reservations_moved` | int | no |  |  |
| `merged_by` | nchar(36) | no |  |  |
| `note` | nvarchar(200) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_guest_merge` (merge_id)
- UNIQUE `uq_merge_merged` (merged_guest_id)

### `idempotency_key`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `idem_key` | nvarchar(128) | no |  | primary key |
| `caller` | nvarchar(64) | no |  | primary key |
| `request_hash` | nchar(64) | no |  |  |
| `response_status` | smallint | no |  |  |
| `response_body` | nvarchar(MAX) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_idempotency_key` (idem_key, caller)

### `inbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `received_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_inbox` (event_id)

### `inventory_night`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `room_type_id` | nchar(36) | no |  | primary key, foreign key to room_type.room_type_id |
| `stay_date` | date | no |  | primary key |
| `capacity` | int | no |  |  |
| `blocked` | int | no | `((0))` |  |
| `held` | int | no | `((0))` |  |
| `confirmed` | int | no | `((0))` |  |
| `ota_remaining` | int | no | `((0))` |  |

Constraints:

- PRIMARY KEY `pk_inventory_night` (room_type_id, stay_date)
- FOREIGN KEY `fk_night_type` (room_type_id) references `room_type` (room_type_id), on delete no action
- CHECK `ck_night_capacity` `(((([blocked]+[held])+[confirmed])+[ota_remaining])<=[capacity])`
- CHECK `ck_night_nonneg` `([capacity]>=(0) AND [blocked]>=(0) AND [held]>=(0) AND [confirmed]>=(0) AND [ota_remaining]>=(0))`

### `maintenance_capacity`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `request_id` | nchar(36) | no |  | primary key |
| `room_type_id` | nchar(36) | no |  | foreign key to room_type.room_type_id |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_maintenance_capacity` (request_id)
- FOREIGN KEY `fk_maint_type` (room_type_id) references `room_type` (room_type_id), on delete no action
- CHECK `ck_maint_dates` `([end_date]>[start_date])`

### `ota_allotment`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `allotment_id` | nchar(36) | no |  | primary key |
| `partner_id` | nvarchar(40) | no |  | foreign key to ota_partner.partner_id |
| `room_type_id` | nchar(36) | no |  | foreign key to room_type.room_type_id |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `quantity` | int | no |  |  |
| `status` | nvarchar(8) | no |  |  |
| `requested_by` | nchar(36) | no |  |  |
| `decided_by` | nchar(36) | yes |  |  |
| `decided_at` | datetime2(0) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_ota_allotment` (allotment_id)
- FOREIGN KEY `fk_allot_partner` (partner_id) references `ota_partner` (partner_id), on delete no action
- FOREIGN KEY `fk_allot_type` (room_type_id) references `room_type` (room_type_id), on delete no action
- CHECK `ck_allot_dates` `([end_date]>[start_date])`
- CHECK `ck_allot_qty` `([quantity]>=(1) AND [quantity]<=(45))`
- CHECK `ck_ota_allotment_status` `([status]=N'RETURNED' OR [status]=N'REJECTED' OR [status]=N'APPROVED' OR [status]=N'PENDING')`

### `ota_allotment_night`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `allotment_id` | nchar(36) | no |  | primary key, foreign key to ota_allotment.allotment_id |
| `stay_date` | date | no |  | primary key |
| `reserved` | int | no |  |  |
| `used` | int | no | `((0))` |  |

Constraints:

- PRIMARY KEY `pk_ota_allotment_night` (allotment_id, stay_date)
- FOREIGN KEY `fk_allot_night` (allotment_id) references `ota_allotment` (allotment_id), on delete no action
- CHECK `ck_allot_night_use` `([used]>=(0) AND [used]<=[reserved])`

### `ota_booking`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `partner_id` | nvarchar(40) | no |  | primary key |
| `external_booking_id` | nvarchar(80) | no |  | primary key |
| `reservation_id` | nchar(36) | no |  | foreign key to reservation.reservation_id |
| `allotment_ref` | nvarchar(80) | yes |  |  |
| `import_id` | nchar(36) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_ota_booking` (partner_id, external_booking_id)
- FOREIGN KEY `fk_ota_res` (reservation_id) references `reservation` (reservation_id), on delete no action

### `ota_import`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `import_id` | nchar(36) | no |  | primary key |
| `partner_id` | nvarchar(40) | no |  | foreign key to ota_partner.partner_id |
| `filename` | nvarchar(120) | no |  |  |
| `rows_total` | int | no |  |  |
| `rows_ok` | int | no |  |  |
| `rows_rejected` | int | no |  |  |
| `report` | json | no |  |  |
| `imported_by` | nchar(36) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_ota_import` (import_id)
- FOREIGN KEY `fk_import_partner` (partner_id) references `ota_partner` (partner_id), on delete no action

### `ota_partner`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `partner_id` | nvarchar(40) | no |  | primary key |
| `name` | nvarchar(80) | no |  |  |
| `active` | tinyint | no | `((1))` |  |

Constraints:

- PRIMARY KEY `pk_ota_partner` (partner_id)

### `outbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `event_type` | nvarchar(64) | no |  |  |
| `aggregate_id` | nchar(36) | no |  |  |
| `aggregate_version` | int | no |  |  |
| `correlation_id` | nchar(36) | no |  |  |
| `payload` | json | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_outbox` (event_id)

### `outbox_delivery`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key, foreign key to outbox.event_id |
| `handler_name` | nvarchar(32) | no |  | primary key |
| `status` | nvarchar(9) | no | `('PENDING')` |  |
| `attempt_count` | int | no | `((0))` |  |
| `next_attempt_at` | datetime2(0) | no |  |  |
| `delivered_at` | datetime2(0) | yes |  |  |
| `last_error` | nvarchar(255) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_outbox_delivery` (event_id, handler_name)
- FOREIGN KEY `fk_delivery_event` (event_id) references `outbox` (event_id), on delete no action
- CHECK `ck_delivery_attempts` `([attempt_count]>=(0))`
- CHECK `ck_outbox_delivery_status` `([status]=N'REVIEW' OR [status]=N'DELIVERED' OR [status]=N'PENDING')`

### `reservation`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `reservation_id` | nchar(36) | no |  | primary key |
| `guest_id` | nchar(36) | no |  | foreign key to guest.guest_id |
| `room_type_id` | nchar(36) | no |  | foreign key to room_type.room_type_id |
| `check_in` | date | no |  |  |
| `check_out` | date | no |  |  |
| `quantity` | tinyint | no |  |  |
| `status` | nvarchar(11) | no |  |  |
| `guarantee` | nvarchar(12) | no | `('NONE')` |  |
| `quote_minor` | bigint | no |  |  |
| `nightly_minor` | int | no |  |  |
| `currency` | nchar(3) | no |  |  |
| `free_cancel_hours` | int | no |  |  |
| `hold_expires_at` | datetime2(0) | no |  |  |
| `version` | int | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `updated_at` | datetime2(0) | no |  |  |
| `code` | nvarchar(10) | yes |  |  |
| `source` | nvarchar(7) | no | `('DIRECT')` |  |
| `adults` | tinyint | no | `((1))` |  |
| `special_requests` | nvarchar(300) | yes |  |  |
| `guarantee_requested` | tinyint | no | `((0))` |  |
| `paid_at` | datetime2(0) | yes |  |  |
| `confirmed_at` | datetime2(0) | yes |  |  |
| `cancelled_at` | datetime2(0) | yes |  |  |
| `no_show_at` | datetime2(0) | yes |  |  |
| `penalty_minor` | bigint | no | `((0))` |  |

Constraints:

- PRIMARY KEY `pk_reservation` (reservation_id)
- FOREIGN KEY `fk_res_guest` (guest_id) references `guest` (guest_id), on delete no action
- FOREIGN KEY `fk_res_type` (room_type_id) references `room_type` (room_type_id), on delete no action
- CHECK `ck_res_dates` `([check_out]>[check_in])`
- CHECK `ck_res_money` `([quote_minor]>=(0) AND [nightly_minor]>(0))`
- CHECK `ck_res_qty` `([quantity]>=(1) AND [quantity]<=(5))`
- CHECK `ck_reservation_guarantee` `([guarantee]=N'OTA_PREPAID' OR [guarantee]=N'PAY_AT_HOTEL' OR [guarantee]=N'PAID' OR [guarantee]=N'NONE')`
- CHECK `ck_reservation_source` `([source]=N'OTA' OR [source]=N'WALK_IN' OR [source]=N'DIRECT')`
- CHECK `ck_reservation_status` `([status]=N'NO_SHOW' OR [status]=N'CHECKED_OUT' OR [status]=N'CHECKED_IN' OR [status]=N'CANCELLED' OR [status]=N'EXPIRED' OR [status]=N'CONFIRMED' OR [status]=N'HELD')`

### `room_type`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `room_type_id` | nchar(36) | no |  | primary key |
| `name` | nvarchar(40) | no |  |  |
| `capacity` | int | no |  |  |
| `nightly_rate_minor` | int | no |  |  |
| `currency` | nchar(3) | no | `('PHP')` |  |
| `slug` | nvarchar(40) | no | `('')` |  |
| `tagline` | nvarchar(120) | no | `('')` |  |
| `description` | nvarchar(700) | no | `('')` |  |
| `max_guests` | tinyint | no | `((2))` |  |
| `bed_type` | nvarchar(60) | no | `('')` |  |
| `size_sqm` | smallint | no | `((0))` |  |
| `amenities` | json | yes |  |  |
| `image` | nvarchar(80) | no | `('')` |  |
| `active` | tinyint | no | `((1))` |  |

Constraints:

- PRIMARY KEY `pk_room_type` (room_type_id)
- UNIQUE `uq_room_type_name` (name)
- UNIQUE `uq_room_type_slug` (slug)
- CHECK `ck_room_type_capacity` `([capacity]>=(0))`
- CHECK `ck_room_type_rate` `([nightly_rate_minor]>(0))`

### Views and stored procedures

| Object | Kind | Parameters | Reads | Writes |
| --- | --- | --- | --- | --- |
| `vw_ActiveGuest` | view |  | `guest` (table) |  |
| `vw_BookingGuestSummary` | view |  | `guest` (table), `reservation` (table) |  |
| `vw_BookingInventoryNight` | view |  | `inventory_night` (table) |  |
| `vw_BookingReservation` | view |  | `guest` (table), `reservation` (table), `room_type` (table) |  |
| `vw_BookingRoomType` | view |  | `room_type` (table) |  |
| `vw_OtaAllotment` | view |  | `ota_allotment` (table) |  |
| `vw_OtaAllotmentUsage` | view |  | `ota_allotment` (table), `ota_allotment_night` (table), `ota_partner` (table), `room_type` (table) |  |
| `vw_OtaImport` | view |  | `ota_import` (table) |  |
| `vw_outbox_due` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_outbox_stuck` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_SoldRoomNight` | view |  | `allocation` (table), `reservation` (table) |  |
| `usp_allocation_setState` | procedure | @reservation_id nchar, @state nvarchar |  | `allocation` (table) |
| `usp_allocation_upsert` | procedure | @reservation_id nchar, @stay_date date, @room_type_id nchar, @quantity tinyint, @state nvarchar |  | `allocation` (table) |
| `usp_audit_search` | procedure | @action_prefix nvarchar, @actor nvarchar, @from_date date, @to_date date, @row_limit int | `audit_log` (table) |  |
| `usp_audit_write` | procedure | @actor_id nvarchar, @actor_role nvarchar, @action nvarchar, @target_type nvarchar, @target_id nvarchar, @detail nvarchar, @ip nvarchar |  | `audit_log` (table) |
| `usp_booking_getRoomType` | procedure | @room_type_id nchar |  |  |
| `usp_booking_listRoomTypes` | procedure |  |  |  |
| `usp_catalog_updateRoomType` | procedure | @room_type_id nchar, @nightly_rate_minor int, @tagline nvarchar, @description nvarchar, @active tinyint |  | `room_type` (table) |
| `usp_guest_anonymize` | procedure | @guest_id nchar, @email nvarchar |  | `guest` (table), `reservation` (table) |
| `usp_guest_correctByAccount` | procedure | @account_id nchar, @full_name nvarchar, @email nvarchar, @phone nvarchar |  | `guest` (table) |
| `usp_guest_create` | procedure | @guest_id nchar, @account_id nchar, @full_name nvarchar, @email nvarchar, @phone nvarchar |  | `guest` (table) |
| `usp_guest_exists` | procedure | @guest_id nchar | `guest` (table) |  |
| `usp_guest_findByAccount` | procedure | @account_id nchar | `guest` (table) |  |
| `usp_guest_findByEmail` | procedure | @email nvarchar | `guest` (table) |  |
| `usp_guest_getByAccount` | procedure | @account_id nchar | `guest` (table) |  |
| `usp_guest_getContact` | procedure | @guest_id nchar | `guest` (table) |  |
| `usp_guest_listActive` | procedure |  | `vw_BookingGuestSummary` (view) |  |
| `usp_guest_lockByAccount` | procedure | @account_id nchar | `guest` (table) |  |
| `usp_guest_lockPair` | procedure | @guest_id_a nchar, @guest_id_b nchar |  |  |
| `usp_guest_moveReservations` | procedure | @from_guest_id nchar, @to_guest_id nchar |  | `reservation` (table) |
| `usp_guest_recordMerge` | procedure | @merge_id nchar, @kept_guest_id nchar, @merged_guest_id nchar, @reservations_moved int, @merged_by nchar, @note nvarchar |  | `guest_merge` (table) |
| `usp_guest_retireMerged` | procedure | @guest_id nchar, @merged_into nchar |  | `guest` (table) |
| `usp_guest_search` | procedure | @like nvarchar | `vw_BookingGuestSummary` (view) |  |
| `usp_guest_setAccount` | procedure | @guest_id nchar, @account_id nchar |  | `guest` (table) |
| `usp_idem_find` | procedure | @idem_key nvarchar, @caller nvarchar | `idempotency_key` (table) |  |
| `usp_idem_save` | procedure | @idem_key nvarchar, @caller nvarchar, @request_hash nchar, @response_status int, @response_body nvarchar, @created_epoch int |  | `idempotency_key` (table) |
| `usp_inbox_record` | procedure | @event_id nchar |  | `inbox` (table) |
| `usp_insight_bookingCounts` | procedure | @from_date date, @to_date date | `reservation` (table) |  |
| `usp_insight_kpiCounts` | procedure | @from_date date, @to_date date | `inventory_night` (table), `reservation` (table), `vw_ActiveGuest` (view) |  |
| `usp_insight_listActiveGuests` | procedure |  | `vw_ActiveGuest` (view) |  |
| `usp_insight_listRoomTypes` | procedure |  | `room_type` (table) |  |
| `usp_insight_soldByNight` | procedure | @from_date date, @to_date date | `vw_SoldRoomNight` (view) |  |
| `usp_insight_stockByNight` | procedure | @from_date date, @to_date date | `inventory_night` (table) |  |
| `usp_insight_totalRooms` | procedure |  | `room_type` (table) |  |
| `usp_inventory_ensureNight` | procedure | @room_type_id nchar, @stay_date date | `room_type` (table) | `inventory_night` (table) |
| `usp_inventory_getNights` | procedure | @room_type_id nchar, @from_date date, @to_date date, @lock bit | `inventory_night` (table), `vw_BookingInventoryNight` (view) |  |
| `usp_inventory_saveNight` | procedure | @room_type_id nchar, @stay_date date, @blocked int, @held int, @confirmed int, @ota_remaining int |  | `inventory_night` (table) |
| `usp_maintenance_recordBlock` | procedure | @request_id nchar, @room_type_id nchar, @start_date date, @end_date date |  | `maintenance_capacity` (table) |
| `usp_ota_approveAllotment` | procedure | @allotment_id nchar, @decided_by nchar |  | `ota_allotment` (table) |
| `usp_ota_bookingExists` | procedure | @partner_id nvarchar, @external_booking_id nvarchar | `ota_booking` (table) |  |
| `usp_ota_findGuestByEmail` | procedure | @email nvarchar | `vw_ActiveGuest` (view) |  |
| `usp_ota_getAllotment` | procedure | @allotment_id nchar | `vw_OtaAllotment` (view) |  |
| `usp_ota_insertAllotment` | procedure | @allotment_id nchar, @partner_id nvarchar, @room_type_id nchar, @start_date date, @end_date date, @quantity int, @requested_by nchar |  | `ota_allotment` (table) |
| `usp_ota_insertAllotmentNight` | procedure | @allotment_id nchar, @stay_date date, @reserved int |  | `ota_allotment_night` (table) |
| `usp_ota_insertBooking` | procedure | @partner_id nvarchar, @external_booking_id nvarchar, @reservation_id nchar, @allotment_ref nvarchar |  | `ota_booking` (table) |
| `usp_ota_insertGuest` | procedure | @guest_id nchar, @full_name nvarchar, @email nvarchar, @phone nvarchar |  | `guest` (table) |
| `usp_ota_insertImport` | procedure | @import_id nchar, @partner_id nvarchar, @filename nvarchar, @rows_total int, @rows_ok int, @rows_rejected int, @report nvarchar, @imported_by nchar |  | `ota_import` (table) |
| `usp_ota_insertReservation` | procedure | @reservation_id nchar, @code nvarchar, @guest_id nchar, @room_type_id nchar, @check_in date, @check_out date, @quantity tinyint, @quote_minor bigint, @nightly_minor int, @adults tinyint |  | `reservation` (table) |
| `usp_ota_listAllotmentNights` | procedure | @allotment_id nchar | `ota_allotment_night` (table) |  |
| `usp_ota_listAllotments` | procedure | @status nvarchar | `vw_OtaAllotmentUsage` (view) |  |
| `usp_ota_listImports` | procedure |  | `vw_OtaImport` (view) |  |
| `usp_ota_listPartners` | procedure |  | `ota_partner` (table) |  |
| `usp_ota_lockAllotment` | procedure | @allotment_id nchar | `ota_allotment` (table) |  |
| `usp_ota_lockAllotmentForImport` | procedure | @partner_id nvarchar, @room_type_id nchar, @check_in date, @check_out date, @quantity int, @night_count int | `ota_allotment` (table), `ota_allotment_night` (table) |  |
| `usp_ota_partnerExists` | procedure | @partner_id nvarchar | `ota_partner` (table) |  |
| `usp_ota_rejectAllotment` | procedure | @allotment_id nchar, @decided_by nchar |  | `ota_allotment` (table) |
| `usp_ota_releaseAllotmentNight` | procedure | @allotment_id nchar, @stay_date date |  | `ota_allotment_night` (table) |
| `usp_ota_returnAllotment` | procedure | @allotment_id nchar, @decided_by nchar |  | `ota_allotment` (table) |
| `usp_ota_useAllotmentNights` | procedure | @allotment_id nchar, @quantity int, @check_in date, @check_out date |  | `ota_allotment_night` (table) |
| `usp_outbox_add` | procedure | @event_id nchar, @event_type nvarchar, @aggregate_id nchar, @aggregate_version int, @correlation_id nchar, @payload nvarchar, @handlers nvarchar |  | `outbox` (table), `outbox_delivery` (table) |
| `usp_outbox_counts` | procedure |  | `outbox_delivery` (table) |  |
| `usp_outbox_due` | procedure | @row_limit int | `vw_outbox_due` (view) |  |
| `usp_outbox_mark_delivered` | procedure | @event_id nchar, @handler_name nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_mark_failed` | procedure | @event_id nchar, @handler_name nvarchar, @attempt_count int, @status nvarchar, @delay_seconds int, @last_error nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_stuck` | procedure | @row_limit int | `vw_outbox_stuck` (view) |  |
| `usp_reservation_clearGuaranteeRequested` | procedure | @reservation_id nchar |  | `reservation` (table) |
| `usp_reservation_countLiveForGuest` | procedure | @guest_id nchar | `reservation` (table) |  |
| `usp_reservation_findIdByCode` | procedure | @code nvarchar | `reservation` (table) |  |
| `usp_reservation_flagGuaranteeRequested` | procedure | @reservation_id nchar |  | `reservation` (table) |
| `usp_reservation_getById` | procedure | @reservation_id nchar |  |  |
| `usp_reservation_getCode` | procedure | @reservation_id nchar | `reservation` (table) |  |
| `usp_reservation_insert` | procedure | @reservation_id nchar, @code nvarchar, @guest_id nchar, @room_type_id nchar, @check_in date, @check_out date, @quantity tinyint, @quote_minor bigint, @nightly_minor int, @currency nchar, @free_cancel_hours int, @hold_expires_at datetime2, @source nvarchar, @adults tinyint, @special_requests nvarchar |  | `reservation` (table) |
| `usp_reservation_listExpiredHoldIds` | procedure | @row_limit int | `reservation` (table) |  |
| `usp_reservation_listForGuest` | procedure | @guest_id nchar | `vw_BookingReservation` (view) |  |
| `usp_reservation_lock` | procedure | @reservation_id nchar | `guest` (table) |  |
| `usp_reservation_markCancelled` | procedure | @reservation_id nchar, @penalty_minor bigint |  | `reservation` (table) |
| `usp_reservation_markConfirmed` | procedure | @reservation_id nchar, @paid_at datetime2 |  | `reservation` (table) |
| `usp_reservation_markNoShow` | procedure | @reservation_id nchar, @penalty_minor bigint |  | `reservation` (table) |
| `usp_reservation_search` | procedure | @guest_account_id nchar, @like nvarchar, @statuses nvarchar, @check_in date, @check_out date, @arrive_from date, @arrive_to date, @ids nvarchar, @guarantee_requested bit, @source nvarchar, @order_by_arrival bit, @row_limit int |  |  |
| `usp_reservation_setStatus` | procedure | @reservation_id nchar, @status nvarchar, @guarantee nvarchar |  | `reservation` (table) |

## Room Operations (`roomops_db`)

### `arrival`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `reservation_id` | nchar(36) | no |  | primary key |
| `room_type_id` | nchar(36) | no |  |  |
| `check_in` | date | no |  |  |
| `check_out` | date | no |  |  |
| `quantity` | tinyint | no |  |  |
| `status` | nvarchar(9) | no |  |  |

Constraints:

- PRIMARY KEY `pk_arrival` (reservation_id)
- CHECK `ck_arrival_status` `([status]=N'NO_SHOW' OR [status]=N'CANCELLED' OR [status]=N'ARRIVED' OR [status]=N'EXPECTED')`

### `arrival_override`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `reservation_id` | nchar(36) | no |  | primary key |
| `requested_by` | nchar(36) | no |  |  |
| `reason` | nvarchar(200) | no |  |  |
| `status` | nvarchar(8) | no |  |  |
| `decided_by` | nchar(36) | yes |  |  |
| `decided_at` | datetime2(0) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_arrival_override` (reservation_id)
- CHECK `ck_arrival_override_status` `([status]=N'REJECTED' OR [status]=N'APPROVED' OR [status]=N'PENDING')`

### `audit_log`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `audit_id` | bigint | no |  | primary key, identity |
| `at` | datetime2(3) | no |  |  |
| `actor_id` | nvarchar(64) | no |  |  |
| `actor_role` | nvarchar(20) | no |  |  |
| `action` | nvarchar(60) | no |  |  |
| `target_type` | nvarchar(30) | no |  |  |
| `target_id` | nvarchar(64) | no |  |  |
| `detail` | json | yes |  |  |
| `ip` | nvarchar(45) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_audit_log` (audit_id)

### `cleaning_task`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `task_id` | nchar(36) | no |  | primary key |
| `room_id` | nchar(36) | no |  | foreign key to room.room_id |
| `assignee` | nchar(36) | yes |  |  |
| `status` | nvarchar(11) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `completed_at` | datetime2(0) | yes |  |  |
| `cleaned_at` | datetime2(0) | yes |  |  |
| `inspected_by` | nchar(36) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_cleaning_task` (task_id)
- FOREIGN KEY `fk_task_room` (room_id) references `room` (room_id), on delete no action
- CHECK `ck_cleaning_task_status` `([status]=N'DONE' OR [status]=N'CLEANED' OR [status]=N'IN_PROGRESS' OR [status]=N'OPEN')`

### `idempotency_key`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `idem_key` | nvarchar(128) | no |  | primary key |
| `caller` | nvarchar(64) | no |  | primary key |
| `request_hash` | nchar(64) | no |  |  |
| `response_status` | smallint | no |  |  |
| `response_body` | nvarchar(MAX) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_idempotency_key` (idem_key, caller)

### `inbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `received_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_inbox` (event_id)

### `maintenance_block`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `block_id` | nchar(36) | no |  | primary key |
| `room_id` | nchar(36) | no |  | foreign key to room.room_id |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `status` | nvarchar(8) | no |  |  |
| `reason` | nvarchar(200) | no |  |  |
| `request_id` | nchar(36) | no |  |  |
| `requested_by` | nchar(36) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `decided_by` | nchar(36) | yes |  |  |
| `decided_at` | datetime2(0) | yes |  |  |
| `decision_note` | nvarchar(200) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_maintenance_block` (block_id)
- UNIQUE `uq_block_request` (request_id)
- FOREIGN KEY `fk_block_room` (room_id) references `room` (room_id), on delete no action
- CHECK `ck_block_dates` `([end_date]>[start_date])`
- CHECK `ck_maintenance_block_status` `([status]=N'REJECTED' OR [status]=N'CONFLICT' OR [status]=N'APPROVED' OR [status]=N'PENDING')`

### `outbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `event_type` | nvarchar(64) | no |  |  |
| `aggregate_id` | nchar(36) | no |  |  |
| `aggregate_version` | int | no |  |  |
| `correlation_id` | nchar(36) | no |  |  |
| `payload` | json | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_outbox` (event_id)

### `outbox_delivery`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key, foreign key to outbox.event_id |
| `handler_name` | nvarchar(32) | no |  | primary key |
| `status` | nvarchar(9) | no | `(N'PENDING')` |  |
| `attempt_count` | int | no | `((0))` |  |
| `next_attempt_at` | datetime2(0) | no |  |  |
| `delivered_at` | datetime2(0) | yes |  |  |
| `last_error` | nvarchar(255) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_outbox_delivery` (event_id, handler_name)
- FOREIGN KEY `fk_delivery_event` (event_id) references `outbox` (event_id), on delete no action
- CHECK `ck_delivery_attempts` `([attempt_count]>=(0))`
- CHECK `ck_outbox_delivery_status` `([status]=N'REVIEW' OR [status]=N'DELIVERED' OR [status]=N'PENDING')`

### `room`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `room_id` | nchar(36) | no |  | primary key |
| `room_type_id` | nchar(36) | no |  |  |
| `room_number` | nvarchar(8) | no |  |  |
| `readiness` | nvarchar(14) | no |  |  |
| `version` | int | no | `((1))` |  |
| `floor` | tinyint | no | `((1))` |  |
| `view_type` | nvarchar(30) | no | `('')` |  |
| `bed_type` | nvarchar(40) | no | `('')` |  |
| `notes` | nvarchar(200) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_room` (room_id)
- UNIQUE `uq_room_number` (room_number)
- CHECK `ck_room_readiness` `([readiness]=N'OUT_OF_SERVICE' OR [readiness]=N'CLEANING' OR [readiness]=N'DIRTY' OR [readiness]=N'OCCUPIED' OR [readiness]=N'READY')`

### `room_assignment`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `assignment_id` | nchar(36) | no |  | primary key |
| `stay_id` | nchar(36) | no |  | foreign key to stay.stay_id |
| `room_id` | nchar(36) | no |  | foreign key to room.room_id |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `active` | tinyint | no | `((1))` |  |

Constraints:

- PRIMARY KEY `pk_room_assignment` (assignment_id)
- FOREIGN KEY `fk_assign_room` (room_id) references `room` (room_id), on delete no action
- FOREIGN KEY `fk_assign_stay` (stay_id) references `stay` (stay_id), on delete no action
- CHECK `ck_assign_dates` `([end_date]>[start_date])`

### `stay`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `stay_id` | nchar(36) | no |  | primary key |
| `reservation_id` | nchar(36) | no |  |  |
| `check_in` | date | no |  |  |
| `check_out` | date | no |  |  |
| `actual_check_in` | datetime2(0) | no |  |  |
| `actual_check_out` | datetime2(0) | yes |  |  |
| `identity_verified_by` | nchar(36) | no |  |  |
| `identity_doc_type` | nvarchar(20) | no |  |  |
| `queue_started_at` | datetime2(0) | yes |  |  |
| `override_by` | nchar(36) | yes |  |  |
| `override_reason` | nvarchar(200) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_stay` (stay_id)
- UNIQUE `uq_stay_reservation` (reservation_id)
- CHECK `ck_stay_dates` `([check_out]>[check_in])`

### Views and stored procedures

| Object | Kind | Parameters | Reads | Writes |
| --- | --- | --- | --- | --- |
| `vw_outbox_due` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_outbox_stuck` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_RoomOpsArrival` | view |  | `arrival` (table) |  |
| `vw_RoomOpsArrivalOverride` | view |  | `arrival_override` (table) |  |
| `vw_RoomOpsCleaningTask` | view |  | `cleaning_task` (table), `room` (table) |  |
| `vw_RoomOpsMaintenanceBlock` | view |  | `maintenance_block` (table), `room` (table) |  |
| `vw_RoomOpsRoom` | view |  | `room` (table) |  |
| `vw_RoomOpsStayRoom` | view |  | `room` (table), `room_assignment` (table), `stay` (table) |  |
| `usp_audit_search` | procedure | @action_prefix nvarchar, @actor nvarchar, @from_date date, @to_date date, @row_limit int | `audit_log` (table) |  |
| `usp_audit_write` | procedure | @actor_id nvarchar, @actor_role nvarchar, @action nvarchar, @target_type nvarchar, @target_id nvarchar, @detail nvarchar, @ip nvarchar |  | `audit_log` (table) |
| `usp_idem_find` | procedure | @idem_key nvarchar, @caller nvarchar | `idempotency_key` (table) |  |
| `usp_idem_save` | procedure | @idem_key nvarchar, @caller nvarchar, @request_hash nchar, @response_status int, @response_body nvarchar, @created_epoch int |  | `idempotency_key` (table) |
| `usp_inbox_record` | procedure | @event_id nchar |  | `inbox` (table) |
| `usp_maintenance_activeForRoom` | procedure | @room_id nchar, @today date | `maintenance_block` (table) |  |
| `usp_outbox_add` | procedure | @event_id nchar, @event_type nvarchar, @aggregate_id nchar, @aggregate_version int, @correlation_id nchar, @payload nvarchar, @handlers nvarchar |  | `outbox` (table), `outbox_delivery` (table) |
| `usp_outbox_counts` | procedure |  | `outbox_delivery` (table) |  |
| `usp_outbox_due` | procedure | @row_limit int | `vw_outbox_due` (view) |  |
| `usp_outbox_mark_delivered` | procedure | @event_id nchar, @handler_name nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_mark_failed` | procedure | @event_id nchar, @handler_name nvarchar, @attempt_count int, @status nvarchar, @delay_seconds int, @last_error nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_stuck` | procedure | @row_limit int | `vw_outbox_stuck` (view) |  |
| `usp_roomops_approveBlock` | procedure | @block_id nchar, @decided_by nchar |  | `maintenance_block` (table) |
| `usp_roomops_assignRoom` | procedure | @assignment_id nchar, @stay_id nchar, @room_id nchar, @start_date date, @end_date date |  | `room` (table), `room_assignment` (table) |
| `usp_roomops_confirmArrival` | procedure | @reservation_id nchar, @room_type_id nchar, @check_in date, @check_out date, @quantity tinyint |  | `arrival` (table) |
| `usp_roomops_decideOverride` | procedure | @reservation_id nchar, @status nvarchar, @decided_by nchar |  | `arrival_override` (table) |
| `usp_roomops_endStay` | procedure | @stay_id nchar |  | `room_assignment` (table), `stay` (table) |
| `usp_roomops_getApprovedOverride` | procedure | @reservation_id nchar | `vw_RoomOpsArrivalOverride` (view) |  |
| `usp_roomops_getBlock` | procedure | @block_id nchar | `vw_RoomOpsMaintenanceBlock` (view) |  |
| `usp_roomops_getOverride` | procedure | @reservation_id nchar | `vw_RoomOpsArrivalOverride` (view) |  |
| `usp_roomops_getRoom` | procedure | @room_id nchar | `vw_RoomOpsRoom` (view) |  |
| `usp_roomops_getStay` | procedure | @reservation_id nchar | `stay` (table) |  |
| `usp_roomops_hasAssignmentOverlap` | procedure | @room_id nchar, @start_date date, @end_date date | `room_assignment` (table) |  |
| `usp_roomops_insertBlock` | procedure | @block_id nchar, @room_id nchar, @start_date date, @end_date date, @status nvarchar, @reason nvarchar, @request_id nchar, @requested_by nchar |  | `maintenance_block` (table) |
| `usp_roomops_insertStay` | procedure | @stay_id nchar, @reservation_id nchar, @check_in date, @check_out date, @identity_verified_by nchar, @identity_doc_type nvarchar, @queue_started_at datetime2, @override_by nchar, @override_reason nvarchar |  | `stay` (table) |
| `usp_roomops_inspectTask` | procedure | @task_id nchar, @room_id nchar, @inspected_by nchar |  | `cleaning_task` (table), `room` (table) |
| `usp_roomops_listBlocks` | procedure | @status nvarchar | `vw_RoomOpsMaintenanceBlock` (view) |  |
| `usp_roomops_listCleaningTasks` | procedure | @statuses nvarchar | `vw_RoomOpsCleaningTask` (view) |  |
| `usp_roomops_listExpectedArrivals` | procedure |  | `vw_RoomOpsArrival` (view) |  |
| `usp_roomops_listOverrides` | procedure | @status nvarchar | `vw_RoomOpsArrivalOverride` (view) |  |
| `usp_roomops_listRooms` | procedure | @room_type_id nchar, @with_stay bit | `room_assignment` (table), `stay` (table), `vw_RoomOpsRoom` (view) |  |
| `usp_roomops_listStayRooms` | procedure | @stay_id nchar | `room_assignment` (table) |  |
| `usp_roomops_listStays` | procedure | @ids nvarchar | `vw_RoomOpsStayRoom` (view) |  |
| `usp_roomops_lockBlockByRequest` | procedure | @request_id nchar | `maintenance_block` (table) |  |
| `usp_roomops_lockCleaningTask` | procedure | @task_id nchar | `cleaning_task` (table) |  |
| `usp_roomops_lockRoom` | procedure | @room_id nchar | `room` (table) |  |
| `usp_roomops_lockStay` | procedure | @reservation_id nchar | `stay` (table) |  |
| `usp_roomops_markTaskCleaned` | procedure | @task_id nchar, @assignee nchar |  | `cleaning_task` (table) |
| `usp_roomops_pickReadyRooms` | procedure | @room_type_id nchar, @quantity int, @check_in date, @check_out date | `room` (table), `room_assignment` (table) |  |
| `usp_roomops_rejectBlock` | procedure | @block_id nchar, @decided_by nchar, @note nvarchar |  | `maintenance_block` (table) |
| `usp_roomops_releaseRoom` | procedure | @room_id nchar, @task_id nchar |  | `cleaning_task` (table), `room` (table) |
| `usp_roomops_reportCleaningMinutes` | procedure | @from_date date, @to_date date | `cleaning_task` (table) |  |
| `usp_roomops_reportQueueSeconds` | procedure | @from_date date, @to_date date | `stay` (table) |  |
| `usp_roomops_reportRoomCounts` | procedure |  | `vw_RoomOpsRoom` (view) |  |
| `usp_roomops_requestOverride` | procedure | @reservation_id nchar, @requested_by nchar, @reason nvarchar |  | `arrival_override` (table) |
| `usp_roomops_roomHasGuest` | procedure | @room_id nchar | `room_assignment` (table) |  |
| `usp_roomops_setArrivalStatus` | procedure | @reservation_id nchar, @status nvarchar, @only_from nvarchar |  | `arrival` (table) |
| `usp_roomops_setBlockRequestId` | procedure | @block_id nchar, @request_id nchar |  | `maintenance_block` (table) |
| `usp_roomops_setBlockStatus` | procedure | @block_id nchar, @status nvarchar, @only_from nvarchar |  | `maintenance_block` (table) |
| `usp_roomops_setRoomStatus` | procedure | @room_id nchar, @readiness nvarchar, @assignee nchar, @task_id nchar |  | `cleaning_task` (table), `room` (table) |
| `usp_roomops_takeRoomOutOfService` | procedure | @room_id nchar |  | `room` (table) |

## Billing (`billing_db`)

### `accounting_export`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `export_id` | nchar(36) | no |  | primary key |
| `batch_ref` | nvarchar(24) | no |  |  |
| `period_from` | date | no |  |  |
| `period_to` | date | no |  |  |
| `status` | nvarchar(9) | no |  |  |
| `row_count` | int | no |  |  |
| `total_minor` | bigint | no |  |  |
| `csv` | nvarchar(MAX) | no |  |  |
| `checksum` | nchar(64) | no |  |  |
| `requested_by` | nchar(36) | no |  |  |
| `approved_by` | nchar(36) | yes |  |  |
| `decided_at` | datetime2(0) | yes |  |  |
| `downloads` | int | no | `((0))` |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_accounting_export` (export_id)
- UNIQUE `uq_export_batch` (batch_ref)
- CHECK `ck_accounting_export_status` `([status]=N'REJECTED' OR [status]=N'APPROVED' OR [status]=N'REQUESTED')`
- CHECK `ck_export_period` `([period_to]>=[period_from])`

### `audit_log`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `audit_id` | bigint | no |  | primary key, identity |
| `at` | datetime2(3) | no |  |  |
| `actor_id` | nvarchar(64) | no |  |  |
| `actor_role` | nvarchar(20) | no |  |  |
| `action` | nvarchar(60) | no |  |  |
| `target_type` | nvarchar(30) | no |  |  |
| `target_id` | nvarchar(64) | no |  |  |
| `detail` | json | yes |  |  |
| `ip` | nvarchar(45) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_audit_log` (audit_id)

### `charge`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `charge_id` | nchar(36) | no |  | primary key |
| `folio_id` | nchar(36) | no |  | foreign key to folio.folio_id |
| `description` | nvarchar(120) | no |  |  |
| `amount_minor` | bigint | no |  |  |
| `currency` | nchar(3) | no |  |  |
| `created_by` | nvarchar(64) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_charge` (charge_id)
- FOREIGN KEY `fk_charge_folio` (folio_id) references `folio` (folio_id), on delete no action
- CHECK `ck_charge_amount` `([amount_minor]>(0))`

### `checkout_session`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `session_id` | nvarchar(80) | no |  | primary key |
| `reservation_id` | nchar(36) | no |  |  |
| `amount_minor` | bigint | no |  |  |
| `currency` | nchar(3) | no |  |  |
| `status` | nvarchar(7) | no |  |  |
| `checkout_url` | nvarchar(400) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_checkout_session` (session_id)
- CHECK `ck_checkout_session_status` `([status]=N'VOID' OR [status]=N'PAID' OR [status]=N'PENDING')`

### `folio`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `folio_id` | nchar(36) | no |  | primary key |
| `reservation_id` | nchar(36) | no |  |  |
| `status` | nvarchar(6) | no |  |  |
| `total_minor` | bigint | no |  |  |
| `currency` | nchar(3) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_folio` (folio_id)
- UNIQUE `uq_folio_reservation` (reservation_id)
- CHECK `ck_folio_status` `([status]=N'CLOSED' OR [status]=N'OPEN')`
- CHECK `ck_folio_total` `([total_minor]>=(0))`

### `idempotency_key`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `idem_key` | nvarchar(128) | no |  | primary key |
| `caller` | nvarchar(64) | no |  | primary key |
| `request_hash` | nchar(64) | no |  |  |
| `response_status` | smallint | no |  |  |
| `response_body` | nvarchar(MAX) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_idempotency_key` (idem_key, caller)

### `inbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `received_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_inbox` (event_id)

### `outbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `event_type` | nvarchar(64) | no |  |  |
| `aggregate_id` | nchar(36) | no |  |  |
| `aggregate_version` | int | no |  |  |
| `correlation_id` | nchar(36) | no |  |  |
| `payload` | json | no |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_outbox` (event_id)

### `outbox_delivery`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key, foreign key to outbox.event_id |
| `handler_name` | nvarchar(32) | no |  | primary key |
| `status` | nvarchar(9) | no | `(N'PENDING')` |  |
| `attempt_count` | int | no | `((0))` |  |
| `next_attempt_at` | datetime2(0) | no |  |  |
| `delivered_at` | datetime2(0) | yes |  |  |
| `last_error` | nvarchar(255) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_outbox_delivery` (event_id, handler_name)
- FOREIGN KEY `fk_delivery_event` (event_id) references `outbox` (event_id), on delete no action
- CHECK `ck_delivery_attempts` `([attempt_count]>=(0))`
- CHECK `ck_outbox_delivery_status` `([status]=N'REVIEW' OR [status]=N'DELIVERED' OR [status]=N'PENDING')`

### `payment`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `payment_id` | nchar(36) | no |  | primary key |
| `reservation_id` | nchar(36) | no |  |  |
| `folio_id` | nchar(36) | yes |  | foreign key to folio.folio_id |
| `provider` | nvarchar(16) | no |  |  |
| `provider_payment_id` | nvarchar(80) | no |  |  |
| `provider_event_id` | nvarchar(80) | yes |  |  |
| `amount_minor` | bigint | no |  |  |
| `currency` | nchar(3) | no |  |  |
| `status` | nvarchar(8) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `method` | nvarchar(20) | yes |  |  |
| `reconciled_at` | datetime2(0) | yes |  |  |
| `reconciled_by` | nchar(36) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_payment` (payment_id)
- UNIQUE `uq_payment_provider_payment` (provider_payment_id)
- FOREIGN KEY `fk_payment_folio` (folio_id) references `folio` (folio_id), on delete no action
- CHECK `ck_payment_amount` `([amount_minor]>(0))`
- CHECK `ck_payment_status` `([status]=N'REVIEW' OR [status]=N'CAPTURED')`

### `refund`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `refund_id` | nchar(36) | no |  | primary key |
| `payment_id` | nchar(36) | no |  | foreign key to payment.payment_id |
| `amount_minor` | bigint | no |  |  |
| `approval` | nvarchar(8) | no |  |  |
| `status` | nvarchar(9) | no |  |  |
| `requested_by` | nvarchar(64) | no |  |  |
| `approved_by` | nchar(36) | yes |  |  |
| `reason` | nvarchar(40) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `completed_at` | datetime2(0) | yes |  |  |
| `decision_note` | nvarchar(200) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_refund` (refund_id)
- FOREIGN KEY `fk_refund_payment` (payment_id) references `payment` (payment_id), on delete no action
- CHECK `ck_refund_amount` `([amount_minor]>(0))`
- CHECK `ck_refund_approval` `([approval]=N'REJECTED' OR [approval]=N'APPROVED' OR [approval]=N'PENDING')`
- CHECK `ck_refund_status` `([status]=N'REJECTED' OR [status]=N'COMPLETED' OR [status]=N'REQUESTED')`

### Views and stored procedures

| Object | Kind | Parameters | Reads | Writes |
| --- | --- | --- | --- | --- |
| `vw_AccountingExportSummary` | view |  | `accounting_export` (table) |  |
| `vw_Charge` | view |  | `charge` (table), `folio` (table) |  |
| `vw_outbox_due` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_outbox_stuck` | view |  | `outbox` (table), `outbox_delivery` (table) |  |
| `vw_Payment` | view |  | `payment` (table) |  |
| `vw_PendingCheckoutSession` | view |  | `checkout_session` (table) |  |
| `vw_Refund` | view |  | `payment` (table), `refund` (table) |  |
| `usp_audit_search` | procedure | @action_prefix nvarchar, @actor nvarchar, @from_date date, @to_date date, @row_limit int | `audit_log` (table) |  |
| `usp_audit_write` | procedure | @actor_id nvarchar, @actor_role nvarchar, @action nvarchar, @target_type nvarchar, @target_id nvarchar, @detail nvarchar, @ip nvarchar |  | `audit_log` (table) |
| `usp_checkout_createSession` | procedure | @session_id nvarchar, @reservation_id nchar, @amount_minor bigint, @currency nchar, @checkout_url nvarchar |  | `checkout_session` (table) |
| `usp_checkout_getForUpdate` | procedure | @session_id nvarchar | `checkout_session` (table) |  |
| `usp_checkout_getPending` | procedure | @session_id nvarchar | `vw_PendingCheckoutSession` (view) |  |
| `usp_checkout_markPaid` | procedure | @session_id nvarchar |  | `checkout_session` (table) |
| `usp_export_addDownload` | procedure | @export_id nchar |  | `accounting_export` (table) |
| `usp_export_decide` | procedure | @export_id nchar, @status nvarchar, @approved_by nchar |  | `accounting_export` (table) |
| `usp_export_get` | procedure | @export_id nchar | `accounting_export` (table) |  |
| `usp_export_getForUpdate` | procedure | @export_id nchar | `accounting_export` (table) |  |
| `usp_export_getLines` | procedure | @from_date date, @to_date date | `vw_Payment` (view), `vw_Refund` (view) |  |
| `usp_export_insert` | procedure | @export_id nchar, @batch_ref nvarchar, @period_from date, @period_to date, @row_count int, @total_minor bigint, @csv nvarchar, @checksum nchar, @requested_by nchar |  | `accounting_export` (table) |
| `usp_export_list` | procedure |  | `vw_AccountingExportSummary` (view) |  |
| `usp_folio_addCharge` | procedure | @folio_id nchar, @charge_id nchar, @description nvarchar, @amount_minor bigint, @currency nchar, @created_by nvarchar |  | `charge` (table), `folio` (table) |
| `usp_folio_close` | procedure | @reservation_id nchar |  | `folio` (table) |
| `usp_folio_getForUpdate` | procedure | @reservation_id nchar | `folio` (table) |  |
| `usp_folio_getId` | procedure | @reservation_id nchar | `folio` (table) |  |
| `usp_folio_getSummary` | procedure | @reservation_id nchar, @lock bit | `folio` (table), `vw_Payment` (view), `vw_Refund` (view) |  |
| `usp_folio_open` | procedure | @reservation_id nchar, @folio_id nchar, @charge_id nchar, @payment_id nchar, @amount_minor bigint, @currency nchar, @guarantee nvarchar |  | `charge` (table), `folio` (table), `payment` (table) |
| `usp_idem_find` | procedure | @idem_key nvarchar, @caller nvarchar | `idempotency_key` (table) |  |
| `usp_idem_save` | procedure | @idem_key nvarchar, @caller nvarchar, @request_hash nchar, @response_status int, @response_body nvarchar, @created_epoch int |  | `idempotency_key` (table) |
| `usp_inbox_record` | procedure | @event_id nchar |  | `inbox` (table) |
| `usp_outbox_add` | procedure | @event_id nchar, @event_type nvarchar, @aggregate_id nchar, @aggregate_version int, @correlation_id nchar, @payload nvarchar, @handlers nvarchar |  | `outbox` (table), `outbox_delivery` (table) |
| `usp_outbox_counts` | procedure |  | `outbox_delivery` (table) |  |
| `usp_outbox_due` | procedure | @row_limit int | `vw_outbox_due` (view) |  |
| `usp_outbox_mark_delivered` | procedure | @event_id nchar, @handler_name nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_mark_failed` | procedure | @event_id nchar, @handler_name nvarchar, @attempt_count int, @status nvarchar, @delay_seconds int, @last_error nvarchar |  | `outbox_delivery` (table) |
| `usp_outbox_stuck` | procedure | @row_limit int | `vw_outbox_stuck` (view) |  |
| `usp_payment_get` | procedure | @payment_id nchar | `vw_Payment` (view) |  |
| `usp_payment_getFirstCaptured` | procedure | @reservation_id nchar | `vw_Payment` (view) |  |
| `usp_payment_hasCapturedForUpdate` | procedure | @reservation_id nchar | `payment` (table) |  |
| `usp_payment_insertOnsite` | procedure | @payment_id nchar, @reservation_id nchar, @folio_id nchar, @method nvarchar, @provider_payment_id nvarchar, @amount_minor bigint, @currency nchar |  | `payment` (table) |
| `usp_payment_insertProvider` | procedure | @payment_id nchar, @reservation_id nchar, @folio_id nchar, @provider nvarchar, @provider_payment_id nvarchar, @provider_event_id nvarchar, @amount_minor bigint, @currency nchar, @status nvarchar |  | `payment` (table) |
| `usp_payment_list` | procedure | @from_date date, @to_date date, @reconciled nchar, @status nvarchar | `refund` (table), `vw_Payment` (view) |  |
| `usp_payment_lockRefundable` | procedure | @reservation_id nchar | `payment` (table), `refund` (table) |  |
| `usp_payment_lockReservation` | procedure | @reservation_id nchar |  |  |
| `usp_payment_otherHeld` | procedure | @reservation_id nchar, @payment_id nchar | `payment` (table), `refund` (table) |  |
| `usp_payment_reconcile` | procedure | @payment_id nchar, @reconciled_by nchar |  | `payment` (table) |
| `usp_payment_reconcileUpTo` | procedure | @up_to_date date, @reconciled_by nchar |  | `payment` (table) |
| `usp_receipt_get` | procedure | @reservation_id nchar | `vw_Charge` (view), `vw_Payment` (view), `vw_Refund` (view) |  |
| `usp_refund_approve` | procedure | @refund_id nchar, @approved_by nchar |  | `refund` (table) |
| `usp_refund_complete` | procedure | @refund_id nchar |  | `refund` (table) |
| `usp_refund_getForApproval` | procedure | @refund_id nchar | `payment` (table), `refund` (table) |  |
| `usp_refund_getForUpdate` | procedure | @refund_id nchar | `refund` (table) |  |
| `usp_refund_list` | procedure | @status nvarchar | `vw_Refund` (view) |  |
| `usp_refund_reject` | procedure | @refund_id nchar, @approved_by nchar, @note nvarchar |  | `refund` (table) |
| `usp_refund_releaseApproval` | procedure | @refund_id nchar |  | `refund` (table) |
| `usp_refund_request` | procedure | @refund_id nchar, @payment_id nchar, @amount_minor bigint, @requested_by nvarchar, @reason nvarchar | `payment` (table) | `refund` (table) |
| `usp_report_openCounts` | procedure |  | `payment` (table), `refund` (table) |  |
| `usp_report_paymentsByDay` | procedure | @from_date date, @to_date date | `vw_Payment` (view) |  |
| `usp_report_reconciliationInput` | procedure | @from_date date, @to_date date | `vw_Payment` (view) |  |
| `usp_report_refundsByDay` | procedure | @from_date date, @to_date date | `vw_Refund` (view) |  |

## Portal (`portal_db`)

### `account`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `account_id` | nchar(36) | no |  | primary key |
| `email` | nvarchar(160) | no |  |  |
| `password_hash` | nvarchar(255) | no |  |  |
| `role` | nvarchar(12) | no |  |  |
| `full_name` | nvarchar(120) | no |  |  |
| `phone` | nvarchar(40) | no |  |  |
| `totp_secret` | nvarchar(64) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `active` | tinyint | no | `((1))` |  |
| `failed_logins` | int | no | `((0))` |  |
| `locked_until` | datetime2(0) | yes |  |  |
| `last_login_at` | datetime2(0) | yes |  |  |
| `marketing_consent` | tinyint | no | `((0))` |  |
| `anonymized_at` | datetime2(0) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_account` (account_id)
- UNIQUE `uq_account_email` (email)
- CHECK `ck_account_role` `([role]=N'steward' OR [role]=N'it' OR [role]=N'manager' OR [role]=N'cashier' OR [role]=N'maintenance' OR [role]=N'housekeeping' OR [role]=N'reception' OR [role]=N'guest')`

### `audit_log`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `audit_id` | bigint | no |  | primary key, identity |
| `at` | datetime2(3) | no |  |  |
| `actor_id` | nvarchar(64) | no |  |  |
| `actor_role` | nvarchar(20) | no |  |  |
| `action` | nvarchar(60) | no |  |  |
| `target_type` | nvarchar(30) | no |  |  |
| `target_id` | nvarchar(64) | no |  |  |
| `detail` | json | yes |  |  |
| `ip` | nvarchar(45) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_audit_log` (audit_id)

### `email_log`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `email_id` | nchar(36) | no |  | primary key |
| `template` | nvarchar(40) | no |  |  |
| `to_email` | nvarchar(160) | no |  |  |
| `subject` | nvarchar(200) | no |  |  |
| `body_html` | nvarchar(MAX) | no |  |  |
| `status` | nvarchar(6) | no |  |  |
| `provider_id` | nvarchar(80) | yes |  |  |
| `error` | nvarchar(200) | yes |  |  |
| `job_id` | nchar(36) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_email_log` (email_id)
- CHECK `ck_email_log_status` `([status]=N'FAILED' OR [status]=N'LOGGED' OR [status]=N'SENT')`

### `inbox`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `event_id` | nchar(36) | no |  | primary key |
| `received_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_inbox` (event_id)

### `notification_job`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `job_id` | nchar(36) | no |  | primary key |
| `type` | nvarchar(40) | no |  |  |
| `reservation_id` | nchar(36) | yes |  |  |
| `status` | nvarchar(7) | no |  |  |
| `attempts` | int | no | `((0))` |  |
| `created_at` | datetime2(0) | no |  |  |
| `sent_at` | datetime2(0) | yes |  |  |
| `account_id` | nchar(36) | yes |  |  |
| `payload` | json | yes |  |  |
| `last_error` | nvarchar(200) | yes |  |  |
| `next_attempt_at` | datetime2(0) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_notification_job` (job_id)
- CHECK `ck_notification_job_status` `([status]=N'FAILED' OR [status]=N'SENT' OR [status]=N'PENDING')`

### `password_reset`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `token_hash` | nchar(64) | no |  | primary key |
| `account_id` | nchar(36) | no |  | foreign key to account.account_id |
| `expires_at` | datetime2(0) | no |  |  |
| `used_at` | datetime2(0) | yes |  |  |
| `created_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_password_reset` (token_hash)
- FOREIGN KEY `fk_reset_account` (account_id) references `account` (account_id), on delete no action

### `privacy_request`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `request_id` | nchar(36) | no |  | primary key |
| `account_id` | nchar(36) | no |  | foreign key to account.account_id |
| `type` | nvarchar(10) | no |  |  |
| `details` | nvarchar(600) | no |  |  |
| `status` | nvarchar(9) | no |  |  |
| `handled_by` | nchar(36) | yes |  |  |
| `resolution_note` | nvarchar(400) | yes |  |  |
| `result` | nvarchar(MAX) | yes |  |  |
| `due_at` | datetime2(0) | no |  |  |
| `created_at` | datetime2(0) | no |  |  |
| `completed_at` | datetime2(0) | yes |  |  |

Constraints:

- PRIMARY KEY `pk_privacy_request` (request_id)
- FOREIGN KEY `fk_privacy_account` (account_id) references `account` (account_id), on delete no action
- CHECK `ck_privacy_request_status` `([status]=N'REJECTED' OR [status]=N'COMPLETED' OR [status]=N'IN_REVIEW' OR [status]=N'OPEN')`
- CHECK `ck_privacy_request_type` `([type]=N'DELETION' OR [type]=N'CORRECTION' OR [type]=N'ACCESS')`

### `rate_limit`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `bucket` | nvarchar(120) | no |  | primary key |
| `window_start` | int | no |  | primary key |
| `hits` | int | no |  |  |

Constraints:

- PRIMARY KEY `pk_rate_limit` (bucket, window_start)

### `report_daily`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `day` | date | no |  | primary key |
| `confirmed` | int | no | `((0))` |  |
| `cancelled` | int | no | `((0))` |  |
| `revenue_minor` | bigint | no | `((0))` |  |
| `refunded_minor` | bigint | no | `((0))` |  |
| `check_ins` | int | no | `((0))` |  |
| `check_outs` | int | no | `((0))` |  |
| `updated_at` | datetime2(0) | no |  |  |

Constraints:

- PRIMARY KEY `pk_report_daily` (day)

### `session`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `session_id` | nvarchar(128) | no |  | primary key |
| `data` | nvarchar(MAX) | no |  |  |
| `updated_at` | int | no |  |  |

Constraints:

- PRIMARY KEY `pk_session` (session_id)

### `sysdiagrams`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `name` | sysname | no |  |  |
| `principal_id` | int | no |  |  |
| `diagram_id` | int | no |  | primary key, identity |
| `version` | int | yes |  |  |
| `definition` | varbinary(MAX) | yes |  |  |

Constraints:

- PRIMARY KEY `PK__sysdiagr__C2B05B61E98C1E41` (diagram_id)
- UNIQUE `UK_principal_name` (principal_id, name)

### Views and stored procedures

| Object | Kind | Parameters | Reads | Writes |
| --- | --- | --- | --- | --- |
| `vw_AccountSummary` | view |  |  |  |
| `vw_AuthAccount` | view |  |  |  |
| `vw_EmailLog` | view |  |  |  |
| `vw_PendingNotificationJob` | view |  |  |  |
| `vw_PrivacyRequest` | view |  |  |  |
| `vw_ReportDaily` | view |  |  |  |
| `sp_alterdiagram` | procedure | @diagramname sysname, @owner_id int, @version int, @definition varbinary |  |  |
| `sp_creatediagram` | procedure | @diagramname sysname, @owner_id int, @version int, @definition varbinary |  |  |
| `sp_dropdiagram` | procedure | @diagramname sysname, @owner_id int |  |  |
| `sp_helpdiagramdefinition` | procedure | @diagramname sysname, @owner_id int |  |  |
| `sp_helpdiagrams` | procedure | @diagramname sysname, @owner_id int |  |  |
| `sp_renamediagram` | procedure | @diagramname sysname, @owner_id int, @new_diagramname sysname |  |  |
| `sp_upgraddiagrams` | procedure |  |  |  |
| `usp_account_anonymize` | procedure | @account_id nchar, @old_email nvarchar, @new_email nvarchar, @password_hash nvarchar |  |  |
| `usp_account_correct` | procedure | @account_id nchar, @full_name nvarchar, @email nvarchar, @phone nvarchar |  |  |
| `usp_account_countActiveIt` | procedure |  |  |  |
| `usp_account_createAdmin` | procedure | @account_id nchar, @email nvarchar, @password_hash nvarchar, @full_name nvarchar, @totp_secret nvarchar, @detail nvarchar |  |  |
| `usp_account_emailTaken` | procedure | @email nvarchar, @account_id nchar |  |  |
| `usp_account_findActiveByEmail` | procedure | @email nvarchar |  |  |
| `usp_account_get` | procedure | @account_id nchar |  |  |
| `usp_account_getCredentials` | procedure | @account_id nchar |  |  |
| `usp_account_getExport` | procedure | @account_id nchar |  |  |
| `usp_account_insert` | procedure | @account_id nchar, @email nvarchar, @password_hash nvarchar, @role nvarchar, @full_name nvarchar, @phone nvarchar, @totp_secret nvarchar, @marketing_consent tinyint |  |  |
| `usp_account_labels` | procedure | @ids nvarchar |  |  |
| `usp_account_list` | procedure | @role nvarchar, @like nvarchar |  |  |
| `usp_account_setActive` | procedure | @account_id nchar, @active tinyint |  |  |
| `usp_account_setPassword` | procedure | @account_id nchar, @password_hash nvarchar, @clear_lock bit |  |  |
| `usp_account_setRole` | procedure | @account_id nchar, @role nvarchar |  |  |
| `usp_account_setTotp` | procedure | @account_id nchar, @totp_secret nvarchar |  |  |
| `usp_account_updateProfile` | procedure | @account_id nchar, @full_name nvarchar, @phone nvarchar, @marketing_consent tinyint |  |  |
| `usp_audit_search` | procedure | @action_prefix nvarchar, @actor nvarchar, @from_date date, @to_date date, @row_limit int |  |  |
| `usp_audit_write` | procedure | @actor_id nvarchar, @actor_role nvarchar, @action nvarchar, @target_type nvarchar, @target_id nvarchar, @detail nvarchar, @ip nvarchar |  |  |
| `usp_auth_getAccount` | procedure | @account_id nchar |  |  |
| `usp_auth_getActiveContact` | procedure | @account_id nchar |  |  |
| `usp_auth_getLogin` | procedure | @email nvarchar |  |  |
| `usp_auth_getProfile` | procedure | @account_id nchar |  |  |
| `usp_auth_purgeResets` | procedure |  |  |  |
| `usp_auth_recordFailure` | procedure | @account_id nchar, @max_fails int, @lock_minutes int |  |  |
| `usp_auth_recordSuccess` | procedure | @account_id nchar |  |  |
| `usp_email_listFor` | procedure | @to_email nvarchar |  |  |
| `usp_email_listRecent` | procedure | @limit int |  |  |
| `usp_emailLog_insert` | procedure | @email_id nchar, @template nvarchar, @to_email nvarchar, @subject nvarchar, @body_html nvarchar, @status nvarchar, @provider_id nvarchar, @error nvarchar, @job_id nchar |  |  |
| `usp_emailLog_isDone` | procedure | @job_id nchar |  |  |
| `usp_health_ping` | procedure |  |  |  |
| `usp_inbox_record` | procedure | @event_id nchar |  |  |
| `usp_notification_listDue` | procedure | @limit int |  |  |
| `usp_notification_markFailed` | procedure | @job_id nchar, @status nvarchar, @attempts int, @last_error nvarchar, @delay_seconds int |  |  |
| `usp_notification_markSent` | procedure | @job_id nchar |  |  |
| `usp_notification_queue` | procedure | @job_id nchar, @type nvarchar, @reservation_id nchar, @account_id nchar, @payload nvarchar |  |  |
| `usp_oversight_emailCounts` | procedure |  |  |  |
| `usp_oversight_jobCounts` | procedure |  |  |  |
| `usp_oversight_jobsNeedingAttention` | procedure |  |  |  |
| `usp_oversight_oldestPendingJob` | procedure |  |  |  |
| `usp_privacy_complete` | procedure | @request_id nchar, @handled_by nchar, @note nvarchar, @result nvarchar |  |  |
| `usp_privacy_countOpen` | procedure | @account_id nchar, @type nvarchar |  |  |
| `usp_privacy_file` | procedure | @request_id nchar, @account_id nchar, @type nvarchar, @details nvarchar |  |  |
| `usp_privacy_get` | procedure | @request_id nchar |  |  |
| `usp_privacy_getResult` | procedure | @request_id nchar, @account_id nchar |  |  |
| `usp_privacy_listForAccount` | procedure | @account_id nchar |  |  |
| `usp_privacy_queue` | procedure | @status nvarchar |  |  |
| `usp_privacy_reject` | procedure | @request_id nchar, @handled_by nchar, @note nvarchar |  |  |
| `usp_privacy_startReview` | procedure | @request_id nchar, @handled_by nchar |  |  |
| `usp_rateLimit_hit` | procedure | @bucket nvarchar, @window_start int |  |  |
| `usp_rateLimit_purge` | procedure | @before int |  |  |
| `usp_reportDaily_add` | procedure | @day date, @confirmed int, @cancelled int, @revenue_minor bigint, @refunded_minor bigint, @check_ins int, @check_outs int |  |  |
| `usp_reportDaily_list` | procedure |  |  |  |
| `usp_reset_create` | procedure | @token_hash nchar, @account_id nchar, @ttl_seconds int |  |  |
| `usp_reset_isValid` | procedure | @token_hash nchar |  |  |
| `usp_reset_lock` | procedure | @token_hash nchar |  |  |
| `usp_reset_markUsed` | procedure | @account_id nchar |  |  |
| `usp_session_destroy` | procedure | @session_id nvarchar |  |  |
| `usp_session_dropForAccount` | procedure | @account_id nchar |  |  |
| `usp_session_purge` | procedure | @before int |  |  |
| `usp_session_read` | procedure | @session_id nvarchar, @min_updated_at int |  |  |
| `usp_session_write` | procedure | @session_id nvarchar, @data nvarchar, @updated_at int |  |  |

