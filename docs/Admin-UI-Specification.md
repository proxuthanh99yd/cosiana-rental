# Cosiana Rental ERP — Admin UI Specification

## Version: 1.0 (Production UI Spec)

---

# 1. Dashboard

## Hiển thị

-   Tổng số phòng:

    -   Available
    -   Occupied
    -   Holding

-   Doanh thu:

    -   Tháng hiện tại
    -   Tháng trước

-   Payments:

    -   Pending
    -   Failed

-   Contracts:
    -   Sắp hết hạn (7–30 ngày)

## Chức năng

-   Filter theo:

    -   Property
    -   Thời gian

-   Click vào widget để điều hướng

---

# 2. Properties

## 2.1 Properties

### Hiển thị

-   Name
-   Address
-   Total units
-   Status

### Chức năng

-   Create / Edit / Soft Delete
-   View detail

---

## 2.2 Room Types

### Hiển thị

-   Name
-   Property
-   Base price
-   Area

### Chức năng

-   Create / Edit
-   Assign property

---

## 2.3 Units

### Hiển thị

-   Unit code
-   Room type
-   Status:
    -   available
    -   occupied
    -   holding
-   Current tenant

### Chức năng

-   Create / Edit
-   View history
-   View availability

---

# 3. Tenants

## Hiển thị

-   Name
-   Phone
-   ID (CCCD / Passport)
-   Active contracts count

## Chức năng

-   Create / Edit
-   View history:
    -   Contracts
    -   Payments
-   Soft delete

---

# 4. Booking

## 4.1 Availability (Calendar)

### Hiển thị

-   Calendar theo:

    -   Unit
    -   Date

-   Màu trạng thái:
    -   Available
    -   Holding
    -   Occupied

### Chức năng

-   Click vào slot → Create Reservation
-   Filter:
    -   Property
    -   Room type

---

## 4.2 Reservations

### Hiển thị

-   Customer
-   Unit
-   Date range
-   Status:
    -   holding
    -   confirmed
    -   expired
    -   cancelled
-   Payment status

### Chức năng

-   Create reservation (manual)
-   Confirm reservation
-   Cancel reservation
-   Convert → Contract

---

# 5. Contracts

## 5.1 Contract List

### Hiển thị

-   Contract No
-   Tenant
-   Unit
-   Start / End date
-   Status:
    -   active
    -   expired
    -   terminated
-   Balance

### Chức năng

-   Create contract
-   Renew contract
-   Terminate contract
-   View detail

---

## 5.2 Contract Detail

### Hiển thị

-   Tenant info
-   Unit info
-   Contract period
-   Pricing
-   Invoice list
-   Payment list

---

## 🔥 Chức năng chính (QUAN TRỌNG)

### 1. Upgrade Room

-   Chọn room type cao hơn hoặc unit tốt hơn
-   Input:
    -   Unit mới
    -   Ngày hiệu lực

### 2. Downgrade Room

-   Chọn room type thấp hơn
-   Input:
    -   Unit mới
    -   Ngày hiệu lực

### 3. Transfer Room

-   Chuyển sang unit khác (cùng hoặc khác loại)
-   Input:
    -   Unit mới
    -   Ngày hiệu lực

---

## 🔁 Flow xử lý (UseCase)

Check availability (unit mới)
Đóng allocation unit cũ
Update contract → unit mới
Ghi lịch sử (contract_unit_history)
Recalculate pricing (nếu có)
Generate invoice adjustment (prorate)
Append ledger entry
Ghi audit log
Dispatch event

---

## ⚠️ Rule

-   Không update trực tiếp `contract.unit_id`
-   Phải có lịch sử unit
-   Phải xử lý prorate nếu giữa kỳ

---

# 6. Billing

## 6.1 Invoices

### Hiển thị

-   Invoice No
-   Contract
-   Amount
-   Paid amount
-   Due date
-   Status:
    -   unpaid
    -   partial
    -   paid
    -   overdue

### Chức năng

-   Create invoice
-   Edit (trước khi paid)
-   Mark overdue

---

## 6.2 Payments

### Hiển thị

-   Payment ID
-   Invoice
-   Amount
-   Method
-   Status:
    -   pending
    -   paid
    -   verified
    -   failed

---

### Chức năng

-   Verify payment
-   Reject payment
-   View detail

---

## ⚠️ Rule

-   Payment verified → không sửa
-   Ledger ghi khi verify

---

# 7. Reports (Ledger)

## Hiển thị

-   Date
-   Type
-   Amount
-   Balance

## Chức năng

-   Filter:
    -   Date range
    -   Property
-   Export Excel

---

## ⚠️ Rule

-   Append-only
-   Không edit / delete

---

# 8. System

## 8.1 Transfers

### Hiển thị

-   Internal transactions

### Chức năng

-   Create transfer

---

## 8.2 Audit Logs

### Hiển thị

-   Action
-   Entity
-   User
-   Before / After data
-   Timestamp

### Chức năng

-   Filter
-   View detail

---

# 9. Tổng kết Workflow

Booking:
Reservation → Payment → Confirm

Contract:
Contract → Invoice → Payment → Ledger

Room Change:
Contract → Upgrade/Downgrade/Transfer → Pricing → Invoice → Ledger

---

# 10. Nguyên tắc thiết kế UI

-   Không expose technical layer (ledger, transfer) cho user thường
-   Group theo workflow:
    -   Booking
    -   Contract
    -   Billing
-   Mọi WRITE phải đi qua UseCase
-   UI chỉ gọi Controller → UseCase

---
