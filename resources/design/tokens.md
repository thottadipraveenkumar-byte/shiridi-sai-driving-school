# Clearway Design System — Token Reference

Visual direction for **Sri Shiridi Sai Driving School** (Milestone 1). Source of truth in code: `application/resources/css/app.css`.

## 1. Color Palette
| Token | Hex | Usage |
|---|---|---|
| `--color-canvas` | `#F8FAFC` | Application background canvas |
| `--color-surface` | `#FFFFFF` | Cards, tables, dialogs, header, sidebar |
| `--color-surface-muted` | `#F1F5F9` | Table headers, subtle hover states, badges |
| `--color-border` | `#E2E8F0` | Primary hairline borders |
| `--color-border-strong` | `#CBD5E1` | Input borders, dividers |
| `--color-ink` | `#0F172A` | Primary headings and body text |
| `--color-ink-secondary` | `#475569` | Labels, secondary descriptions |
| `--color-ink-muted` | `#64748B` | Captions, timestamps, placeholders |
| `--color-brand` | `#1E293B` | Primary actions, active sidebar state |
| `--color-accent` | `#D97706` | Focus rings, brand warmth, highlight indicators |
| `--color-success` | `#059669` | Completed / Present / Paid |
| `--color-warning` | `#D97706` | Expiring Soon / Pending / Partial |
| `--color-danger` | `#DC2626` | Expired – Incomplete / Conflict / Overdue |
| `--color-info` | `#2563EB` | Scheduled / Informational notices |

## 2. Typography Scale
- **Display:** `text-[28px] leading-[36px] font-semibold tracking-tight`
- **H1:** `text-[22px] leading-[30px] font-semibold tracking-tight`
- **H2:** `text-[18px] leading-[26px] font-semibold`
- **H3:** `text-[15px] leading-[22px] font-semibold`
- **Body:** `text-[14px] leading-[20px]`
- **Caption / Meta:** `text-[12px] leading-[16px]`
- **Operational Numbers:** Use `.tabular-nums` on registration IDs, dates, durations, and currency amounts.

## 3. Spacing, Grid & Breakpoints
- **Base Unit:** `4px` (`gap-4` = `16px` mobile, `gap-6` = `24px` desktop).
- **Container:** `max-w-7xl` (`1280px`) inside the main content area.
- **Breakpoints:** `sm` (`640px`), `md` (`768px`), `lg` (`1024px` — persistent sidebar threshold), `xl` (`1280px`).

## 4. Brand Mark
The `BrandMark` component (`application/resources/js/Components/BrandMark.jsx`) currently renders a temporary `SSS` typographic monogram. Replace it in one place when official logo assets are added to `resources/design/`.
