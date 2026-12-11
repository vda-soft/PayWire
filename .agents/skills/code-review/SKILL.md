---
name: code-review
description: |
  Provides comprehensive code review guidance for the PayWire project (PHP 8.4, Symfony 8.1+, Composer).
  Covers AGENTS.md compliance, application layers (Core / Gateway / Bridge), payment domain logic
  (order, capture, refund, webhooks, idempotency, HMAC verification), security, static analysis (PHPStan),
  testing (PHPUnit), and architecture validation.
  Use when: reviewing pull requests, conducting PR reviews, code review, establishing review standards,
  mentoring developers, architecture reviews, security audits, checking code quality, finding bugs,
  giving feedback on code changes in PayWire.
allowed-tools:
  - read_file
  - grep_search
  - semantic_search
  - file_search
  - get_errors
  - execute_code
  - run_in_terminal
  - validate_cves
  - list_dir
---

# Code Review Skill (PayWire)

Transform code reviews from gatekeeping to knowledge sharing through constructive feedback, systematic analysis, and collaborative improvement.

## When to Use This Skill

- Reviewing pull requests and code changes in PayWire
- Establishing code review standards for the PayWire team
- Mentoring developers through reviews
- Conducting architecture reviews (Core / Gateway / Bridge layers)
- Creating review checklists and guidelines
- Improving team collaboration
- Reducing code review cycle time
- Maintaining code quality standards per AGENTS.md

## Core Principles

### 1. The Review Mindset

**Goals of Code Review:**
- Catch bugs and edge cases
- Ensure code maintainability
- Share knowledge across team
- Enforce coding standards
- Improve design and architecture
- Build team culture

**Not the Goals:**
- Show off knowledge
- Nitpick formatting (use php-cs-fixer / ECS)
- Block progress unnecessarily
- Rewrite to your preference

### 2. Effective Feedback

**Good Feedback is:**
- Specific and actionable
- Educational, not judgmental
- Focused on the code, not the person
- Balanced (praise good work too)
- Prioritized (critical vs nice-to-have)

```markdown
❌ Bad: "This is wrong."
✅ Good: "This could cause a race condition when multiple users
         access simultaneously. Consider using a mutex here."

❌ Bad: "Why didn't you use X pattern?"
✅ Good: "Have you considered the Repository pattern? It would
         make this easier to test. Here's an example: [link]"

❌ Bad: "Rename this variable."
✅ Good: "[nit] Consider `userCount` instead of `uc` for
         clarity. Not blocking if you prefer to keep it."
```

### 3. Review Scope

**What to Review:**
- Logic correctness and edge cases
- Security vulnerabilities (HMAC verification, IP whitelist, no PAN/CVV logging)
- Performance implications
- Test coverage and quality (PHPUnit 11)
- Error handling
- Documentation and comments
- API design and naming
- Architectural fit (Core / Gateway / Bridge separation)
- AGENTS.md compliance

**What Not to Review Manually:**
- Code formatting (use php-cs-fixer)
- Import organization
- Linting violations (PHPStan, ECS)
- Simple typos

## Review Process

### Phase 1: Context Gathering

Before diving into code, understand:

1. Read PR description and linked issue / spec (`.agents/specs/`)
2. Check PR size (>400 lines? Ask to split)
3. Review CI/CD status (`composer ci` — tests, static analysis, architecture)
4. Understand the business requirement (payment flow, webhook, idempotency)
5. Note any relevant architectural decisions (ADRs)

### Phase 2: High-Level Review

1. **Architecture & Design** - Does the solution fit the problem?
   - For significant changes, consult [Architecture Review Guide](reference/architecture-review-guide.md)
   - Check SOLID principles, coupling/cohesion, anti-patterns
   - Verify layer placement: Core (framework-agnostic), Gateway (partner-specific), Bridge (Symfony/Doctrine glue)
   - No direct ORM relationships between modules
2. **Performance Assessment** - Are there performance concerns?
   - For performance-critical code, consult [Performance Review Guide](reference/performance-review-guide.md)
   - Check: Algorithm complexity, N+1 queries, memory usage
3. **File Organization** - Are new files in the right places?
4. **Testing Strategy** - Are there tests covering edge cases? (Test behavior, not definitions)

### Phase 3: Line-by-Line Review

For each file, check:

- **Logic & Correctness** - Edge cases, off-by-one, null checks, race conditions
- **Security** - Input validation, injection risks, HMAC webhook verification, PayU IP whitelist, no PAN/CVV/secrets in logs, Idempotency-Key (UUID v7)
- **Performance** - N+1 queries, unnecessary loops, memory leaks
- **Maintainability** - Clear names, single responsibility, comments
- **Reuse** - Before accepting new code, search for existing utilities/helpers. Check adjacent files and shared modules.

### Phase 4: Summary & Decision

1. Summarize key concerns
2. Highlight what you liked
3. Make clear decision:
   - ✅ Approve
   - 💬 Comment (minor suggestions)
   - 🔄 Request Changes (must address)
4. Offer to pair if complex

## Local Reference Guides

Detailed review guides are available locally in `.agents/skills/code-review/reference/`:

| Guide | File | Key Topics |
|-------|------|------------|
| **Architecture Review** | [reference/architecture-review-guide.md](reference/architecture-review-guide.md) | SOLID principles, coupling/cohesion, anti-patterns, dependency direction, Clean Architecture layers |
| **Security Review** | [reference/security-review-guide.md](reference/security-review-guide.md) | OWASP Top 10, input validation, SQLi/XSS/CSRF/SSRF/IDOR, dependency security, secure logging |
| **Code Quality** | [reference/code-quality-universal.md](reference/code-quality-universal.md) | Reuse audit, parameter sprawl, leaky abstractions, nested conditionals, stringly-typed code, TOCTOU, no-op updates, redundant state |
| **Common Bugs** | [reference/common-bugs-checklist.md](reference/common-bugs-checklist.md) | Language-specific bug patterns, common pitfalls |
| **Review Best Practices** | [reference/code-review-best-practices.md](reference/code-review-best-practices.md) | Communication, reviewer mindset, giving feedback, severity labels |
| **Performance Review** | [reference/performance-review-guide.md](reference/performance-review-guide.md) | Algorithm complexity, N+1 queries, memory leaks, caching |
| **SQL Injection Prevention** | [reference/cross-cutting-sql-injection-prevention.md](reference/cross-cutting-sql-injection-prevention.md) | Parameterized queries, ORM safety, dynamic identifiers, detection |
| **XSS Prevention** | [reference/cross-cutting-xss-prevention.md](reference/cross-cutting-xss-prevention.md) | Output encoding, CSP, input validation vs encoding, detection |
| **N+1 Queries** | [reference/cross-cutting-n-plus-one-queries.md](reference/cross-cutting-n-plus-one-queries.md) | Eager loading, batch fetching, DataLoader, detection |
| **Error Handling** | [reference/cross-cutting-error-handling-principles.md](reference/cross-cutting-error-handling-principles.md) | Fail fast, error hierarchy, anti-patterns, logging |
| **Async & Concurrency** | [reference/cross-cutting-async-concurrency-patterns.md](reference/cross-cutting-async-concurrency-patterns.md) | Structured concurrency, actors, async/await patterns |
| **Review Checklist** | [assets/review-checklist.md](assets/review-checklist.md) | Quick reference checklist for code reviews, severity labels, decision matrix, time budget |

Use these guides during Phase 2 (High-Level Review) and Phase 3 (Line-by-Line Review) for deeper analysis on specific topics.

## Review Techniques

### Technique 1: The Checklist Method

Use the PayWire-specific checklist above for consistent reviews.

### Technique 2: The Question Approach

Instead of stating problems, ask questions:

```markdown
❌ "This will fail if the list is empty."
✅ "What happens if `items` is an empty array?"

❌ "You need error handling here."
✅ "How should this behave if the PayU API call fails?"
```

### Technique 3: Suggest, Don't Command

Use collaborative language:

```markdown
❌ "You must change this to use readonly class."
✅ "Suggestion: readonly class might make this DTO more immutable. What do you think?"

❌ "Extract this into a function."
✅ "This logic appears in 3 places. Would it make sense to extract it?"
```

### Technique 4: Differentiate Severity

Use labels to indicate priority:

- 🔴 `[blocking]` - Must fix before merge
- 🟡 `[important]` - Should fix, discuss if disagree
- 🟢 `[nit]` - Nice to have, not blocking
- 💡 `[suggestion]` - Alternative approach to consider
- 📚 `[learning]` - Educational comment, no action needed
- 🎉 `[praise]` - Good work, keep it up!

## Tools It May Use

- `read_file` — reading source, configuration, and instruction files
- `grep_search` / `semantic_search` — searching for symbols and patterns in code
- `file_search` — locating files by name
- `get_errors` — checking compilation/lint errors in edited files
- `execute_code` — running standalone verification scripts
- `run_in_terminal` — running composer, php, git commands (bash)
- `validate_cves` — scanning Composer dependencies for known vulnerabilities

## What It Avoids

- No commits or pushes (the user performs commits manually)
- No manual editing of generated or vendored files
- No adding new dependencies or architecture layers without explicit consent
- No making product decisions that belong to the user
