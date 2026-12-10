# Domain Mechanics

This document describes the app-level rules and flows behind events, activities, proposals, participation, groups, and play preferences.

## Entity Lifecycle

```mermaid
flowchart TD
    User[User] --> Event[Event]
    Event --> Slot[Slot]
    User --> Activity[Activity]
    Activity --> Proposal[ActivityProposal]
    Proposal --> Decision[AcceptOrReject]
    Decision --> Slot
    Activity --> Participation[ActivityUser]
    Participation --> Waitlist[ActivityWaitlistEntry]
```

## Hosting Modes For Activities

Activities move through explicit hosting modes:

- `DRAFT`
- `SELF_HOSTED`
- `PROPOSED_TO_EVENT`
- `SCHEDULED_ON_EVENT`

Joinability rules depend on these modes. Participation is allowed only for joinable modes (self-hosted or scheduled on event), and cancelled activities are always blocked.

## Visibility Rules

- Public event pages are accessible by slug.
- Public activity pages require the activity to be attached to a public event (or self-hosted under the public browse constraints).
- Browse is unified under `/search`.

Key practical effect: not every existing activity row is publicly visible; visibility is constrained by hosting mode and event/slot state.

## Proposal Mechanics

## Submit

- A user proposes an activity to an event.
- Optional preferred free slots can be attached to the proposal.
- Event owner and maintainers can be notified (except when the submitter is on that event’s review team — owner or maintainer).

### Player game requests

- A signed-in user can request a **game tag** (not a full activity) for an event while proposal UI is allowed.
- One pending request per user per event per game tag; repeat submit is rejected.
- The requester may withdraw a pending request from the event page (or My proposals); organizers are not notified.
- Organizers see requests grouped by game on the event **Player requests** tab (separate from host proposals).
- Scheduling from a group opens the existing organizer **Schedule activity** sheet with the game name prefilled; on save the activity receives the game tag plus related tags from `tag_relations`, all pending requests for that game are accepted, and each requesting player is enrolled when capacity, bans, and roster rules allow. If the player already has another overlapping scheduled signup, they are not auto-enrolled and receive a notification so they can switch themselves.
- Group ignore/reject follows the same semantics as host proposals (reject notifies; ignore does not).

## Auto-Accept Path

When preferred slots are provided, the system can auto-accept only if there is a free non-approval slot that fits:

- activity type compatibility,
- slot duration fit,
- slot capacity fit.

If no fitting slot exists, proposal remains pending.

When the proposer is on the event review team (owner or maintainer), a pending host proposal can also auto-accept into a fitting free slot even if preferred slots require approval. Site-wide admin rights alone do not grant that bypass on someone else's event.

## Manual Accept/Reject

- Accept assigns the activity to a chosen free slot (or auto-selects a fitting free slot when no slot ID is provided).
- When no empty slot exists, the organizer accepts by naming the new slot and setting its start time; the app creates a slot fitted to the activity (type, duration, capacity) and completes acceptance.
- Reject clears accepted slot, marks proposal rejected, and notifies the creator.
- Ignore keeps the proposal pending but sets `ignored_at` so it leaves the organizer inbox without notifying the creator; the activity stays proposed to the event until accept or reject.
- Unignore clears `ignored_at` and returns the proposal to the organizer inbox.
- Accept/reject trigger status updates and notifications to the proposal creator; ignore/unignore do not.

### Private discussion (host proposals only)

- Each **host** `ActivityProposal` may have a private discussion thread between the proposing host and the event’s review team (owner and co-organizers).
- Access is context-only (not the public activity/event discussion). Either side can open it from the organizer proposals inbox or the host **My proposals** list, in an overlay sheet with live updates.
- New posts notify the other participant(s). Player game requests do not get this thread.

## Organizer Schedule Without Proposal

Event organizers (and co-organizers) can create a scheduled activity and its slot in one modal from the event page. That path does not go through `ActivityProposal`; the activity is created already in `SCHEDULED_ON_EVENT`.

## Participation And Waitlist Mechanics

## Join

Join is blocked if:

- the activity is cancelled,
- hosting mode is not joinable,
- user already participates,
- user is already on waitlist,
- activity requires approval (user should join waitlist instead),
- participant limit is reached,
- the activity host has banned the user (also blocks waitlist, invites, and host waitlist approval).

## Waitlist

Users can join waitlist when:

- activity requires approval, or
- activity is full.

Hosts can approve waitlist entries (for approval-required activities), subject to:

- ownership/authorization checks,
- capacity checks,
- signup validation checks.

When a participant leaves, waitlist auto-promotion happens only when approval is not required; approval-required activities leave the spot open for host selection.

## Host Roster Controls

Hosts can:

- mark participants absent/unmark absent,
- move participants to waitlist,
- remove participants,
- ban a user from all of their activities (from the user contact popup, if they have hosted at least once).

Banning removes the user from the host’s upcoming roster and waitlist rows and blocks future joins; past activities are left unchanged. Unban only clears the ban (no automatic re-join).

Host self-removal/move protections are enforced where applicable.

## Platform account block (admin)

Admins can **block** a member from the Filament Users list, user edit page, or Content moderation profiles tab. A block signs the user out, clears their sessions, and rejects password and OAuth login until an admin **unblocks** them. Public history and profile presentation stay unchanged (unlike self-service account deletion, which anonymises the user). This is separate from a **host ban**, which only affects joining that host’s activities.

Administrator accounts cannot be blocked.

## Reputation Warning

A `!` indicator appears on a user’s badge when they have been banned by at least two distinct hosts, or marked absent at least three times. Ban and absence counts are shown on the user contact popup statistics tab.

## Authorization Model

- Admin users can modify any entity.
- Non-admin users can modify entities only when `created_by` matches their user ID.
- Proposal and participation decisions use these ownership checks for protected actions.

## Groups And Shared Availability

- **Group** is a shared availability party (not Organization). The creator is owner (`created_by`) and is always a member. New groups default to **private** visibility.
- **Private** groups are visible only to members (and admins). **Public** groups can be discovered and joined by any signed-in user via open join; switching back to private keeps existing members but stops new discovery/joins.
- Only the owner may invite (via `UserRequestType::GroupInvite`), remove members, rename, change visibility, or delete the group. Other members may leave.
- Non-members who can open a public group page see summary metadata only (name, description, tags, area, member count)—not the shared availability calendar or member roster until they join.
- **Availability is global per user:** weekday defaults and date exceptions live on the user profile; every group aggregates members’ resolved status for each calendar day.
- Resolve order for a date: date exception → weekday default → uncertain when no defaults are stored.
- Group calendar UI shows per-day available counts, optional minimum-available / all-members filters, and day detail lists (available / unavailable / uncertain).
- Owners set optional **location** (play area) and **tags**. The **Discover** tab lists users whose play preferences overlap those tags/area so members can invite them.
- From a calendar day, a member can create an activity prefilled with that date. Members marked **available** that day (except the host, and except users the host has banned) can be enrolled automatically, up to activity capacity.

## Play Preferences And Browse Matching

- Each user may set a **play area** (map bbox/radius) and **interest tags** on the profile Play preferences tab.
- Those preferences appear on the user contact preview when the viewer is allowed to open it.
- Browse `/search` can apply the signed-in user’s preferences in one step (tags + play-area bbox). Find groups can filter public groups by the same play area and by tags.

## Time, Audit, And Deletion Conventions

- Datetimes are stored in UTC.
- Profile timezone controls displayed time in UI.
- Core entities include audit columns (`created_by`, `updated_by`) populated from authenticated context.
- Soft deletes are used on key models.

Additional deletion guardrails:

- Activities scheduled on events or with roster pressure cannot be hard deleted.
- Events with scheduled activities or signup pressure are expected to be cancelled instead of hard-deleted.
