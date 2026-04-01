---
tags: [moc, home]
aliases: [home, index, start-here]
---

# Cosiana Rental ERP — Knowledge Base

> WordPress plugin quản lý cho thuê phòng/căn hộ. PHP 8.1+, enterprise architecture.

---

## Quick Start

| What | Where |
|------|-------|
| Plugin entry point | `cosiana-rental.php` |
| Namespace root | `Cosiana\` |
| Table prefix | `{wp_prefix}cosiana_` |
| Plugin slug | `cosiana-rental` |
| PHP version | 8.1+ (strict_types, enums, readonly) |

---

## Maps of Content

### Architecture
- [[Architecture Overview]] — Layered architecture, request flows, patterns
- [[Container]] — IoC / Dependency Injection
- [[ServiceProvider]] — Wiring all bindings
- [[Router]] — Admin menu system
- [[TransactionManager]] — Nested transactions with savepoints
- [[Migration System]] — 22 incremental migrations
- [[Plugin Lifecycle]] — Activation, deactivation, boot

### Domain Layer
- [[Entity Relationship Diagram]] — Full ERD with Mermaid
- [[Entities]] — 9 rich domain entities with state machines
- [[Value Objects]] — Money, DateRange, ContractNo, PaymentStatus, PeriodType
- [[Policies]] — ContractPolicy, PaymentPolicy, UnitAvailabilityPolicy
- [[Events]] — 7 domain events, dispatched after commit

### Service & Use Case Layer
- [[Services Overview]] — 11 services with validation rules
- [[UseCases Overview]] — 12 transaction orchestrators
- [[Validation Rules]] — 9 rule implementations
- [[AbstractRepository]] — Base repository + SoftDeletes

### Presentation Layer
- [[Controllers]] — 10 admin controllers
- [[AJAX Endpoints]] — 9 wp_ajax hooks
- [[Assets]] — CSS/JS module-split strategy

### Database & Security
- [[Schema Reference]] — All 12 tables, columns, indexes
- [[Security Model]] — AuthZ, CSRF, SQL injection, encryption, XSS

### Business Flows
- [[Booking to Active Contract]] — Full lifecycle with deposit deduction
- [[Quick Pay Flow]] — One-click payment
- [[Unit Transfer Flow]] — Move contract between units
- [[Refund Flow]] — Credit refund process

### Runbooks
- [[Cron Jobs]] — 3 scheduled jobs (expiry, holdings, overdue)
- [[Error Handling]] — Exception hierarchy, controller patterns

### Reference
- [[Helpers]] — DateHelper, MoneyHelper, StringHelper, TenantCrypto
- [[Glossary]] — Term definitions

---

## Graph View Tags

Use these tags to filter the Obsidian graph:

| Tag | Notes |
|-----|-------|
| `#architecture` | Core infrastructure |
| `#domain` | Entities, VOs, policies, events |
| `#service` | Services, use cases, validation |
| `#presentation` | Controllers, templates, assets |
| `#database` | Schema, migrations |
| `#security` | AuthZ, CSRF, encryption |
| `#flow` | Business process flows |
| `#runbook` | Operational guides |
| `#reference` | Helpers, glossary |
| `#moc` | Maps of Content |
