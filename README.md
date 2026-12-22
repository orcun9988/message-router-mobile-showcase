# MessagePilot - SMS Forwarder | App Store Product Showcase

MessagePilot automatically forwards SMS messages received on an iPhone to destinations such as Telegram or email according to user-defined rules. This public repository demonstrates the supporting mobile architecture through routing rules, local audit logs and background delivery workers.

**Live product:** [MessagePilot - SMS Forwarder on the Apple App Store](https://apps.apple.com/us/app/messagepilot-sms-forwarder/id6762195478) - iOS 1.2.0, published by Orcun Ozer.

> **Portfolio snapshot:** this repository is intentionally incomplete. Production endpoints, credentials, receipt validation, subscription logic, background orchestration and most application source files were deliberately removed. The original product remains private; the material here exists only to demonstrate architecture, UI thinking and representative engineering decisions.

## Real App Store screenshots

These are the actual screenshots used on the public Apple App Store listing, not generated mockups.

<p align="center">
  <img src="docs/images/messagepilot-app-store-1.jpg" width="31%" alt="MessagePilot production dashboard" />
  <img src="docs/images/messagepilot-app-store-2.jpg" width="31%" alt="MessagePilot rule creation flow" />
  <img src="docs/images/messagepilot-app-store-3.jpg" width="31%" alt="MessagePilot production settings" />
</p>

The screenshots contain no customer message content, destination addresses, credentials or private account data.

## What the private product demonstrates

- Flutter/Dart mobile application architecture with BLoC-style state management
- Rule-based routing with sender, content and time-window predicates
- Destination adapters for email, chat and webhook-based services
- Android background receivers/services and iOS share/automation integration
- Local history, retry state, delivery status and privacy-aware logging
- Remote configuration, licence/subscription checks and controlled feature access
- Turkish/English localisation and platform-specific setup guidance

## Architecture

```mermaid
flowchart LR
    A[Platform message event] --> B[Normaliser]
    B --> C[Rule engine]
    C --> D{Matched destinations}
    D --> E[Delivery adapters]
    E --> F[Retry and backoff]
    F --> G[Local audit log]
    H[Remote configuration] --> C
```

## Included code

A small set of representative excerpts is included:

| File | What it shows |
|---|---|
| `showcase/routing_rule.dart` | Immutable rule model and pure matching logic |
| `showcase/delivery_gateway.dart` | Interface boundary, with the production transport intentionally omitted |
| `showcase/ios/RetryingSender.swift` | Delivery from the iOS automation entry point: bounded timeout, retry with backoff across candidate endpoints, and a privacy-safe failure reason reported for diagnosis |
| `showcase/backend/dns_pin.php` | DNS pinning for outbound API calls, so a stalling resolver cannot push a delivery past the client's timeout |
| `showcase/backend/outbound_send.php` | One outbound delivery call with a fixed time budget and a single retry that can never duplicate a message |

These files are representative, not a drop-in copy of the commercial application. They do not form a runnable app or a deployable backend: endpoints, authentication, payload schema, quota checks, storage and the calling code are left out.

### An engineering note: "failed" forwards that were actually delivered

Production logs showed occasional forwards recorded as failed although the message had arrived. The hosting provider's DNS resolver stalled intermittently, each stall added seconds to an outbound call, and the mobile client timed out before the backend finished. Two changes addressed it: the backend now pins resolved addresses and keeps its worst case below the client's timeout (`dns_pin.php`, `outbound_send.php`), and the client retries transient network failures and reports why a forward failed (`RetryingSender.swift`).

## Security and privacy

- No API keys, tokens, webhook URLs, domains, phone numbers or personal identifiers
- No deployable backend: only two isolated helper excerpts, without endpoints, authentication, storage, billing, licence or store-receipt code
- No production bundle identifiers or signing material
- No AI-agent configuration, transcripts or private development notes
- New repository history; no commits were copied from the private source repository

## Technology

Flutter, Dart, Android/Kotlin, iOS/Swift, local persistence, background tasks, REST/JSON and webhook integrations.

## Status

Public portfolio showcase only. Not intended for production use or redistribution.
