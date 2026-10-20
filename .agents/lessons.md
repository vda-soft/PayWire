# Lessons

| Tag | Date | Rule |
|---|---|---|
| L001 | 2026-10-20 | No behavioral rules in marker-interface docblocks |

---

## L001 — No behavioral rules in marker-interface docblocks

**Date:** 2026-10-20
**Trigger:** Added a 5-line docblock to `OrderCreateRequestExtension` (a marker interface),
justifying it as "valuable, not redundant". User challenged it.

**What went wrong:** The docblock stated *"it does not wrap itself in a grouping key"* — but
`Settings` legitimately wraps itself in `['settings' => ...]`, because `settings` is a real PayU
key. The removed artificial key was `three_ds`, not `settings`. The docblock was not merely
redundant, it was **imprecise**, and on a marker interface there is no code to correct it.

**Rule:** Marker interfaces exist for typing, not for describing payload behavior. Behavioral
rules belong where they are observable and enforced — in the implementations. A docblock that
generalizes across implementations will drift the moment one implementation legitimately varies.
Default to no docblock; add one only when it states something no implementation can demonstrate.
