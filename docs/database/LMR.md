# Logical Model of Relationships (LMR)

Generated from the SQL Server catalog by `php scripts/gen-data-dictionary.php`. Do not edit by hand.

Four small services, each with its own database. A line in a diagram is a real FOREIGN KEY constraint inside one database. Links between services are by id only and are listed after the diagrams.

## Booking (`booking_db`)

```mermaid
erDiagram
  allocation {
    nchar reservation_id PK,FK
    date stay_date PK,FK
    nchar room_type_id FK
  }
  audit_log {
    bigint audit_id PK
  }
  guest {
    nchar guest_id PK
  }
  guest_merge {
    nchar merge_id PK
    nchar merged_guest_id UK
  }
  idempotency_key {
    nvarchar idem_key PK
    nvarchar caller PK
  }
  inbox {
    nchar event_id PK
  }
  inventory_night {
    nchar room_type_id PK,FK
    date stay_date PK
  }
  maintenance_capacity {
    nchar request_id PK
    nchar room_type_id FK
  }
  ota_allotment {
    nchar allotment_id PK
    nvarchar partner_id FK
    nchar room_type_id FK
  }
  ota_allotment_night {
    nchar allotment_id PK,FK
    date stay_date PK
  }
  ota_booking {
    nvarchar partner_id PK
    nvarchar external_booking_id PK
    nchar reservation_id FK
  }
  ota_import {
    nchar import_id PK
    nvarchar partner_id FK
  }
  ota_partner {
    nvarchar partner_id PK
  }
  outbox {
    nchar event_id PK
  }
  outbox_delivery {
    nchar event_id PK,FK
    nvarchar handler_name PK
  }
  reservation {
    nchar reservation_id PK
    nchar guest_id FK
    nchar room_type_id FK
  }
  room_type {
    nchar room_type_id PK
    nvarchar name UK
    nvarchar slug UK
  }
  inventory_night ||--o{ allocation : "fk_alloc_night"
  reservation ||--o{ allocation : "fk_alloc_res"
  room_type ||--o{ inventory_night : "fk_night_type"
  room_type ||--o{ maintenance_capacity : "fk_maint_type"
  ota_partner ||--o{ ota_allotment : "fk_allot_partner"
  room_type ||--o{ ota_allotment : "fk_allot_type"
  ota_allotment ||--o{ ota_allotment_night : "fk_allot_night"
  reservation ||--o{ ota_booking : "fk_ota_res"
  ota_partner ||--o{ ota_import : "fk_import_partner"
  outbox ||--o{ outbox_delivery : "fk_delivery_event"
  guest ||--o{ reservation : "fk_res_guest"
  room_type ||--o{ reservation : "fk_res_type"
```

| Table | Foreign key | Parent table | Columns |
| --- | --- | --- | --- |
| `allocation` | `fk_alloc_night` | `inventory_night` | room_type_id, stay_date → room_type_id, stay_date |
| `allocation` | `fk_alloc_res` | `reservation` | reservation_id → reservation_id |
| `inventory_night` | `fk_night_type` | `room_type` | room_type_id → room_type_id |
| `maintenance_capacity` | `fk_maint_type` | `room_type` | room_type_id → room_type_id |
| `ota_allotment` | `fk_allot_partner` | `ota_partner` | partner_id → partner_id |
| `ota_allotment` | `fk_allot_type` | `room_type` | room_type_id → room_type_id |
| `ota_allotment_night` | `fk_allot_night` | `ota_allotment` | allotment_id → allotment_id |
| `ota_booking` | `fk_ota_res` | `reservation` | reservation_id → reservation_id |
| `ota_import` | `fk_import_partner` | `ota_partner` | partner_id → partner_id |
| `outbox_delivery` | `fk_delivery_event` | `outbox` | event_id → event_id |
| `reservation` | `fk_res_guest` | `guest` | guest_id → guest_id |
| `reservation` | `fk_res_type` | `room_type` | room_type_id → room_type_id |

## Room Operations (`roomops_db`)

```mermaid
erDiagram
  arrival {
    nchar reservation_id PK
  }
  arrival_override {
    nchar reservation_id PK
  }
  audit_log {
    bigint audit_id PK
  }
  cleaning_task {
    nchar task_id PK
    nchar room_id FK
  }
  idempotency_key {
    nvarchar idem_key PK
    nvarchar caller PK
  }
  inbox {
    nchar event_id PK
  }
  maintenance_block {
    nchar block_id PK
    nchar room_id FK
    nchar request_id UK
  }
  outbox {
    nchar event_id PK
  }
  outbox_delivery {
    nchar event_id PK,FK
    nvarchar handler_name PK
  }
  room {
    nchar room_id PK
    nvarchar room_number UK
  }
  room_assignment {
    nchar assignment_id PK
    nchar stay_id FK
    nchar room_id FK
  }
  stay {
    nchar stay_id PK
    nchar reservation_id UK
  }
  room ||--o{ cleaning_task : "fk_task_room"
  room ||--o{ maintenance_block : "fk_block_room"
  outbox ||--o{ outbox_delivery : "fk_delivery_event"
  room ||--o{ room_assignment : "fk_assign_room"
  stay ||--o{ room_assignment : "fk_assign_stay"
```

| Table | Foreign key | Parent table | Columns |
| --- | --- | --- | --- |
| `cleaning_task` | `fk_task_room` | `room` | room_id → room_id |
| `maintenance_block` | `fk_block_room` | `room` | room_id → room_id |
| `outbox_delivery` | `fk_delivery_event` | `outbox` | event_id → event_id |
| `room_assignment` | `fk_assign_room` | `room` | room_id → room_id |
| `room_assignment` | `fk_assign_stay` | `stay` | stay_id → stay_id |

## Billing (`billing_db`)

```mermaid
erDiagram
  accounting_export {
    nchar export_id PK
    nvarchar batch_ref UK
  }
  audit_log {
    bigint audit_id PK
  }
  charge {
    nchar charge_id PK
    nchar folio_id FK
  }
  checkout_session {
    nvarchar session_id PK
  }
  folio {
    nchar folio_id PK
    nchar reservation_id UK
  }
  idempotency_key {
    nvarchar idem_key PK
    nvarchar caller PK
  }
  inbox {
    nchar event_id PK
  }
  outbox {
    nchar event_id PK
  }
  outbox_delivery {
    nchar event_id PK,FK
    nvarchar handler_name PK
  }
  payment {
    nchar payment_id PK
    nchar folio_id FK
    nvarchar provider_payment_id UK
  }
  refund {
    nchar refund_id PK
    nchar payment_id FK
  }
  folio ||--o{ charge : "fk_charge_folio"
  outbox ||--o{ outbox_delivery : "fk_delivery_event"
  folio ||--o{ payment : "fk_payment_folio"
  payment ||--o{ refund : "fk_refund_payment"
```

| Table | Foreign key | Parent table | Columns |
| --- | --- | --- | --- |
| `charge` | `fk_charge_folio` | `folio` | folio_id → folio_id |
| `outbox_delivery` | `fk_delivery_event` | `outbox` | event_id → event_id |
| `payment` | `fk_payment_folio` | `folio` | folio_id → folio_id |
| `refund` | `fk_refund_payment` | `payment` | payment_id → payment_id |

## Portal (`portal_db`)

```mermaid
erDiagram
  account {
    nchar account_id PK
    nvarchar email UK
  }
  audit_log {
    bigint audit_id PK
  }
  email_log {
    nchar email_id PK
  }
  inbox {
    nchar event_id PK
  }
  notification_job {
    nchar job_id PK
  }
  password_reset {
    nchar token_hash PK
    nchar account_id FK
  }
  privacy_request {
    nchar request_id PK
    nchar account_id FK
  }
  rate_limit {
    nvarchar bucket PK
    int window_start PK
  }
  report_daily {
    date day PK
  }
  session {
    nvarchar session_id PK
  }
  sysdiagrams {
    sysname name UK
    int principal_id UK
    int diagram_id PK
  }
  account ||--o{ password_reset : "fk_reset_account"
  account ||--o{ privacy_request : "fk_privacy_account"
```

| Table | Foreign key | Parent table | Columns |
| --- | --- | --- | --- |
| `password_reset` | `fk_reset_account` | `account` | account_id → account_id |
| `privacy_request` | `fk_privacy_account` | `account` | account_id → account_id |

## Links between services (by id, no database foreign key)

A database cannot reference another database's table, so these columns hold the id of a row that another service owns. The owning service is the one whose table has that id as its primary key.

| Service | Table | Column | Owner |
| --- | --- | --- | --- |
| Booking | `guest` | `account_id` | Portal `account` |
| Room Operations | `arrival` | `room_type_id` | Booking `room_type` |
| Room Operations | `maintenance_block` | `request_id` | Booking `maintenance_capacity` |
| Room Operations | `room` | `room_type_id` | Booking `room_type` |
| Billing | `checkout_session` | `reservation_id` | Booking `reservation` |
| Billing | `folio` | `reservation_id` | Booking `reservation` |
| Billing | `payment` | `reservation_id` | Booking `reservation` |
| Portal | `notification_job` | `reservation_id` | Booking `reservation` |

