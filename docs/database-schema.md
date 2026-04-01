# Cosiana Rental ERP — Database Schema

> Version 3.0  
> MySQL | WordPress ($wpdb) compatible  
> Financial-safe | Idempotent | Scalable

---

## 1. Tổng quan quan hệ

Property
↓
RoomType
↓
Unit
↓
Reservation → Contract → Invoice → Payment → Ledger

---

## 2. Tables Definition (DDL)

---

### 2.1 `cosiana_properties`

```sql
CREATE TABLE cosiana_properties (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    address TEXT,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL
);
2.2 cosiana_room_types
CREATE TABLE cosiana_room_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    base_price INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,

    INDEX idx_property (property_id)
);
2.3 cosiana_units
CREATE TABLE cosiana_units (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_type_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(50) NOT NULL,
    status ENUM('available', 'occupied', 'maintenance') DEFAULT 'available',

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,

    UNIQUE KEY uk_unit_code (code),
    INDEX idx_room_type (room_type_id)
);
2.4 cosiana_tenants
CREATE TABLE cosiana_tenants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(255),
    id_number VARBINARY(255),

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL
);
2.5 cosiana_reservations
CREATE TABLE cosiana_reservations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    unit_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,

    start_date DATE NOT NULL,
    end_date DATE NOT NULL,

    deposit_amount INT NOT NULL,
    status ENUM('pending', 'confirmed', 'expired', 'cancelled') DEFAULT 'pending',

    holding_expires_at DATETIME NULL,

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,

    INDEX idx_unit (unit_id),
    INDEX idx_tenant (tenant_id),
    INDEX idx_status (status)
);
2.6 cosiana_contracts
CREATE TABLE cosiana_contracts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id BIGINT UNSIGNED NULL,

    unit_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,

    contract_no VARCHAR(50) NOT NULL,

    start_date DATE NOT NULL,
    end_date DATE NOT NULL,

    rent_amount INT NOT NULL,
    deposit_amount INT NOT NULL,

    status ENUM('active', 'terminated', 'expired') DEFAULT 'active',

    created_by BIGINT UNSIGNED,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,

    UNIQUE KEY uk_contract_no (contract_no),
    INDEX idx_unit (unit_id),
    INDEX idx_tenant (tenant_id)
);
2.7 cosiana_invoices
CREATE TABLE cosiana_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contract_id BIGINT UNSIGNED NOT NULL,

    invoice_no VARCHAR(50) NOT NULL,

    period_start DATE NOT NULL,
    period_end DATE NOT NULL,

    total_amount INT NOT NULL,
    paid_amount INT DEFAULT 0,

    due_date DATE NOT NULL,

    status ENUM('pending', 'partial', 'paid', 'overdue') DEFAULT 'pending',

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,

    UNIQUE KEY uk_invoice_no (invoice_no),
    INDEX idx_contract (contract_id),
    INDEX idx_status (status)
);
2.8 cosiana_payments
CREATE TABLE cosiana_payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,

    amount INT NOT NULL,

    method ENUM('cash', 'bank_transfer') NOT NULL,
    transaction_ref VARCHAR(100) NULL,

    idempotency_key VARCHAR(64) NULL,

    status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',

    paid_at DATETIME NULL,
    verified_at DATETIME NULL,
    verified_by BIGINT UNSIGNED NULL,

    created_at DATETIME NOT NULL,

    UNIQUE KEY uk_transaction_ref (transaction_ref),
    UNIQUE KEY uk_idempotency (idempotency_key),
    INDEX idx_invoice (invoice_id),
    INDEX idx_status (status)
);
2.9 cosiana_ledger (Append-only)
CREATE TABLE cosiana_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    entity_type ENUM('invoice', 'payment', 'contract') NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,

    entry_type ENUM('debit', 'credit') NOT NULL,
    amount INT NOT NULL,

    description VARCHAR(255),

    created_at DATETIME NOT NULL,

    INDEX idx_entity (entity_type, entity_id)
);
2.10 cosiana_transfers
CREATE TABLE cosiana_transfers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    contract_id BIGINT UNSIGNED NOT NULL,

    from_unit_id BIGINT UNSIGNED NOT NULL,
    to_unit_id BIGINT UNSIGNED NOT NULL,

    price_diff INT NOT NULL,

    effective_date DATE NOT NULL,

    created_at DATETIME NOT NULL
);
2.11 cosiana_availability
CREATE TABLE cosiana_availability (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    unit_id BIGINT UNSIGNED NOT NULL,

    date DATE NOT NULL,
    status ENUM('available', 'reserved', 'occupied') NOT NULL,

    UNIQUE KEY uk_unit_date (unit_id, date),
    INDEX idx_unit (unit_id)
);
2.12 cosiana_audit_logs
CREATE TABLE cosiana_audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    action VARCHAR(100) NOT NULL,
    entity VARCHAR(100) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,

    before_data JSON,
    after_data JSON,

    user_id BIGINT UNSIGNED,
    created_at DATETIME NOT NULL,

    INDEX idx_entity (entity, entity_id)
);
3. Invariants (BẮT BUỘC)
1 unit tại 1 thời điểm → chỉ 1 contract active
payment.verified → immutable (không update amount)
ledger → append-only (không update/delete)
balance → realtime = total - SUM(payments)
4. Idempotency & Concurrency
UNIQUE (transaction_ref)
UNIQUE (idempotency_key)
SELECT * FROM cosiana_payments WHERE id = ? FOR UPDATE;
5. Best Practices
✔ Dùng INT cho tiền (không dùng FLOAT)
✔ Dùng FOR UPDATE để lock row khi verify payment
✔ Audit log cho mọi thao tác tài chính
✔ Không query chéo bảng trong Repository
✔ Tách Query layer cho report/filter
6. Anti-Patterns
❌ UPDATE payment đã verified
❌ DELETE ledger
❌ JOIN cross-module trong Repository
❌ Lưu data financial trong wp_posts/wp_postmeta
❌ Không dùng transaction cho financial flow
7. Mapping với Architecture
Module	Table
Reservation	cosiana_reservations
Contract	cosiana_contracts
Invoice	cosiana_invoices
Payment	cosiana_payments
Ledger	cosiana_ledger
Audit	cosiana_audit_logs
8. Ghi chú
Schema này fit hoàn toàn với kiến trúc v3.0
Sẵn sàng scale nhiều property
Safe cho financial workflow (production-ready)
```
