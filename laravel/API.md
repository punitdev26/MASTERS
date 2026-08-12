# Master India Inventory REST API

Production base URL: `https://mastersindia.puniterp.com/api/v1`

Send `Accept: application/json` on every request. After login, send the returned token as `Authorization: Bearer YOUR_TOKEN`. Tokens expire after 90 days and can be revoked by logging out.

## Authentication

### Login

`POST /login`

```json
{
  "email": "admin@example.com",
  "password": "YOUR_PASSWORD",
  "device_name": "Android App"
}
```

The response includes `token`, `token_type`, `expires_at`, and the authenticated `user`. Store the token securely; do not place it in URLs or logs.

- `GET /me` — authenticated user
- `POST /logout` — revoke the current token

## Dashboard and inventory

- `GET /dashboard` — stock totals, production-line totals, recent movements
- `GET /inventory/options` — stock categories, products/items, lines, movement types
- `GET /inventory` — paginated ledger
- `GET /inventory/{id}` — one movement
- `POST /inventory` — record a movement

## Saved custom labels

`GET /custom-labels` returns the paginated saved-label library. Every result includes its physical size, border/background appearance, and positioned elements with `attribute_name`, `value`, coordinates, width, font size, font weight, and alignment.

Optional filters:

- `search` — label-name search
- `size` — `100x100`, `100x150`, `75x75`, `50x50`, or `75x50`
- `page` and `per_page` — pagination

Example:

```http
GET /custom-labels?size=75x50&per_page=20
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

Inventory filters: `from`, `to`, `line`, `category`, `search`, `page`, `per_page`.

Example inward movement:

```json
{
  "transaction_date": "2026-07-20",
  "reference_number": "APP-0001",
  "stock_category": "baby_product",
  "item_id": 1,
  "production_line_id": 1,
  "movement_type": "inward",
  "quantity": 250.5,
  "unit": "kg",
  "remarks": "Received from production"
}
```

Allowed stock categories: `scrap`, `dross`, `mother_coil`, `baby_product`. Allowed movements: `inward`, `produced`, `outward`, `used`. Outward/used requests are rejected if available stock is insufficient.

Inventory movements can also include `gross_weight`, `tare_weight`, and `net_weight` (or the equivalent `*_kg` keys). These values are stored directly on the inventory record and returned under `data.weights`; `weighbridge_entry_id` remains supported for truck-linked weights.

Phase 1 inventory movements may include `source_module`. Supported app values include `weighbridge_inward`, `scrap_yard_to_line`, `line_to_scrap_yard`, `dross_weight`, `line_output`, `baby_inward`, `baby_inward_mother_consumption`, and `coil_dispatch`. Inventory responses include `source_module`, `source_module_label`, and the signed inventory effect as `signed_quantity`.

Truck Entry only creates/synchronizes a weighbridge record. A completed `Empty exit` posts the calculated net weight once as Scrap `inward`; a dispatch-mode truck exit is marked as not requiring an inventory posting because coil stock is deducted through the barcode Dispatch workflow.

Weighbridge responses include `inventory_posting` with `required`, `status`, and `transaction_count`. Status is one of `not_ready`, `pending`, `posted`, or `not_required`.

## Transaction-wise inventory entries

Transaction groups let the app start one operation, save any number of Mother Coil, Baby Coil, Scrap, and Dross inventory entries under it, and then complete it. This is additive: existing `POST /inventory` requests still work without a `transaction_id`.

### 1. Start transaction

`POST /transaction-groups/start`

```json
{
  "transaction_id": "TXN-APP-1001",
  "started_at": "2026-08-11T10:00:00+05:30",
  "remarks": "Morning production shift"
}
```

`transaction_id`, `started_at`, and `remarks` are optional. If `transaction_id` is omitted, the server generates one such as `TXN-20260811-100000-A1B2`. Save the returned `data.transaction_id` in the app.

### 2. Save an entry under the transaction

Recommended endpoint:

`POST /transaction-groups/TXN-APP-1001/entries`

The body is the same as the existing `POST /inventory` body:

```json
{
  "transaction_date": "2026-08-11",
  "reference_number": "MC-APP-1001",
  "record_id": "MC-HL8IZV5WRQ-777B",
  "stock_category": "mother_coil",
  "item_id": 1,
  "production_line_id": 2,
  "movement_type": "produced",
  "quantity": 100.000,
  "gross_weight": 110.000,
  "tare_weight": 10.000,
  "net_weight": 100.000,
  "unit": "kg",
  "remarks": "Mother coil line output"
}
```

You can also use the original endpoint and add `transaction_id` to its body:

`POST /inventory`

```json
{
  "transaction_id": "TXN-APP-1001",
  "transaction_date": "2026-08-11",
  "reference_number": "BABY-APP-1001",
  "stock_category": "baby_product",
  "item_id": 1,
  "production_line_id": 2,
  "movement_type": "produced",
  "quantity": 80.000,
  "unit": "kg"
}
```

Use one of these stock category values for every entry: `mother_coil`, `baby_product`, `scrap`, or `dross`. Existing item validation and insufficient-stock validation are unchanged.

### 3. Stop/complete transaction

`POST /transaction-groups/TXN-APP-1001/stop`

```json
{
  "completed_at": "2026-08-11T12:30:00+05:30",
  "remarks": "Morning shift completed"
}
```

Both fields are optional. The server uses the current time if `completed_at` is omitted. A completed transaction cannot accept new entries and returns HTTP `409` if the app tries to add one.

### 4. Retrieve transaction-wise data

- `GET /transaction-groups` — paginated transaction list
- `GET /transaction-groups/TXN-APP-1001` — one transaction with category/movement summary
- `GET /transaction-groups/TXN-APP-1001/entries` — paginated entries under that transaction

Transaction-list filters: `status` (`active` or `completed`), `from`, `to`, `category`, `search`, `page`, `per_page`.

Entry-list filters: `category`, `movement`, `page`, `per_page`.

Example:

```http
GET /transaction-groups/TXN-APP-1001/entries?category=mother_coil&per_page=100
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

Every returned inventory entry now includes `transaction_id`. It is `null` for older or ungrouped inventory entries.

### Available Mother Coils for Baby Inward

Use this endpoint after the user selects a Baby Coil Product:

```http
GET /inventory/available-mother-coils
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

Optional filters: `production_line_id`, `item_id`, `page`, and `per_page`.

Each result includes the Mother Coil `record_id`, product, production line, quantity, and gross/tare/net weights. After the app saves the Baby Inward produced entry and its paired Mother Coil outward entry using `Baby Inward` remarks containing the selected `MC-...` ID, that coil is automatically removed from this available list. The Baby Inventory API result includes the selected ID as `source_mother_coil_record_id`.

### Coil traceability IDs

Production lines have a required unique uppercase `code` (for example `PL01`). Before saving a coil inventory entry, reserve its permanent ID on the server:

```http
POST /coil-identities/reserve
```

```json
{
  "production_line_id": 1,
  "coil_type": "mother",
  "parent_record_id": null
}
```

Mother Coil IDs use `LINE-MOTHER_SERIAL-DDMMYY`, for example `01-0002-130826`. Baby Coil IDs use `LINE-MOTHER_SERIAL-BABY_SERIAL-DDMMYY`, for example `01-0002-001-130826`. Mother serials use at least four digits and Baby serials use at least three digits. Serial numbers are atomic, permanent, and incremental per production line and coil type; unused reservations are never reused. Send the returned ID as `record_id`. Baby Coil entries also store the complete selected Mother Coil ID separately as `parent_record_id`, so the shorter visible ID does not lose backend traceability. Laravel validates and consumes the reservation when the inventory entry is created.

Existing coil records retain their legacy IDs. A production line code cannot be changed after its first coil ID has been reserved.

## Product and operations CRUD

Each resource supports list, detail, create, update, and delete:

| Resource | Base endpoint |
|---|---|
| Baby coil products | `/baby-products` |
| Production lines | `/production-lines` |
| Raw materials | `/raw-materials` |

Use `GET /resource`, `GET /resource/{id}`, `POST /resource`, `PUT /resource/{id}`, and `DELETE /resource/{id}`. Lists accept `search`, `page`, and `per_page`.

Baby product payload:

```json
{
  "name": "Baby Coil 400 mm",
  "is_active": true,
  "parameters": [{"name": "Width", "value": "400", "unit": "mm"}]
}
```

Production-line payload:

```json
{
  "name": "Line 03 - Finishing",
  "is_active": true,
  "mother_coil_products": [1],
  "dross_types": [1, 2]
}
```

Raw-material payload:

```json
{"name": "Aluminium Scrap", "is_active": true, "variants": ["Clean", "Mixed"]}
```

## Master-data CRUD

Base pattern: `/masters/{type}`. Each type supports list, detail, create, update, and delete using the same HTTP methods described above.

| Type | Fields |
|---|---|
| `customers` | `name`, `phone`, `is_active` |
| `dross-types` | `name`, `is_active` |
| `dross` | `name`, `dross_type_id`, `is_active` |
| `mother-coils` | `name`, `is_active` |
| `staff` | `name`, `phone`, `email`, `designation`, `employee_code`, `password`, `is_active` |
| `suppliers` | `name`, `phone`, `is_active` |
| `weighbridges` | `name`, `area`, `is_active` |
| `metal-alloys` | `name`, `code_number`, `is_active` |

Create returns HTTP `201`; reads and updates return `200`. Validation errors return `422`, invalid/expired authentication returns `401`, and missing records return `404`. If a record is already linked to inventory or another master, deletion safely deactivates it instead.

Creating a staff member also creates a linked application login. Staff can sign in through the normal web login screen or `POST /login` using their email and password. Password is required when creating staff and optional when updating; omit it during an update to retain the current password. Setting `is_active` to `false` immediately disables web/API login and revokes that staff member's API tokens.
