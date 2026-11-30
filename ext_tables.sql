# TYPO3 derives the columns from the TCA; these differ from what it would derive.

CREATE TABLE tx_twevents_event (
	# An IANA time zone identifier, not free text
	timezone varchar(64) DEFAULT 'Europe/Berlin' NOT NULL,
	# A language tag of BCP 47, such as "en"
	main_language varchar(35) DEFAULT '' NOT NULL,
	# The link to register shows unless an editor holds it back
	show_ticket_link smallint unsigned DEFAULT '1' NOT NULL,
	# The uid of a single page, not a list
	page int(10) unsigned DEFAULT '0' NOT NULL,
	# Start and end as Unix timestamps, which DataHandler stores from start, end and time zone, for lists in any time
	# zone; not in the TCA, see EventTimes
	start_at bigint DEFAULT '253402300799' NOT NULL,
	over_at bigint DEFAULT '0' NOT NULL,
	# When the event is announced and when its ticket sales start and end, from its named points in time, or 0 without
	# them; see EventTimes
	announce_at bigint DEFAULT '0' NOT NULL,
	sales_start_at bigint DEFAULT '0' NOT NULL,
	sales_end_at bigint DEFAULT '0' NOT NULL,
	KEY list (over_at, start_at)
);

CREATE TABLE tx_twevents_session (
	# A language tag of BCP 47, such as "de", or empty for the language of the event
	language varchar(35) DEFAULT '' NOT NULL
);

CREATE TABLE tx_twevents_organization (
	# Six decimal places locate a building, two only a town
	latitude decimal(9,6) DEFAULT NULL,
	longitude decimal(9,6) DEFAULT NULL
);

CREATE TABLE tx_twevents_milestone (
	# A value of MilestoneKind
	kind varchar(32) DEFAULT 'announcement' NOT NULL,
	KEY event (event, sys_language_uid)
);

CREATE TABLE tx_twevents_call_template (
	# Values of CallKind and CallSelection
	kind varchar(16) DEFAULT 'talk' NOT NULL,
	selection varchar(16) DEFAULT 'open' NOT NULL
);

CREATE TABLE tx_twevents_call (
	KEY event (event)
);

CREATE TABLE tt_content (
	# A point in time of the event on the page and its edge, such as "tickets.start", see MilestoneItems
	tx_twevents_visible_from varchar(64) DEFAULT '' NOT NULL,
	tx_twevents_visible_until varchar(64) DEFAULT '' NOT NULL
);
