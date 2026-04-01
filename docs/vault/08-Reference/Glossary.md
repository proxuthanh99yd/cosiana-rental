---
tags: [reference, glossary]
aliases: [glossary, terms]
---

# Glossary

| Term | Definition |
|------|-----------|
| **Booking** | A contract in `booking` status — unit is reserved but deposit not yet paid |
| **Active Contract** | Contract where deposit is fully paid; rent invoices exist |
| **Terminated** | Contract manually ended before `end_date` |
| **Expired** | Contract past `end_date`, auto-expired by [[Cron Jobs\|ContractExpiryJob]] |
| **Deposit Invoice** | Invoice type `deposit` — created at booking time |
| **Rent Invoice** | Invoice type `rent` — generated monthly after contract activation |
| **Adjustment Invoice** | Invoice type `adjustment` — created on [[Unit Transfer Flow\|unit transfer]] when price differs |
| **Quick Pay** | One-click payment flow: create + auto-verify in single transaction |
| **Refundable Amount** | Excess deposit after deduction from rent invoices |
| **Deposit Deduction** | Reverse-chronological application of deposit to rent invoices |
| **Transfer** | Moving a contract from one unit to another |
| **Ledger** | Append-only financial log tracking all debits/credits |
| **Soft Delete** | `deleted_at` timestamp instead of hard DELETE |
| **Idempotency Key** | Unique key on payments to prevent duplicate processing |
| **Holding Period** | 48-hour reservation expiry window |
| **Savepoint** | MySQL nested transaction point (`cosiana_sp_{depth}`) |
| **VND** | Vietnamese Dong — all amounts stored as integer (no decimals) |
| **Contract No** | Format: `CSN-YYYY-NNNN` (e.g., `CSN-2026-0003`) |
| **Invoice No** | Format: `INV-YYYYMM-NNNN` (e.g., `INV-202603-0008`) |
| **Transaction Ref** | Format: `TXN-YYYYMMDDHHMMSS-XXXXXXXX` |
