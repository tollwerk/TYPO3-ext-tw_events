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

CREATE TABLE tx_twevents_proposal (
	# Values of CallKind and ProposalStatus
	kind varchar(16) DEFAULT 'talk' NOT NULL,
	status varchar(16) DEFAULT 'submitted' NOT NULL,
	attendance_mode varchar(16) DEFAULT 'offline' NOT NULL,
	# Language of the site at the submission, in which the mails about the proposal go out
	language int(11) DEFAULT '0' NOT NULL,
	KEY call_uid (call_uid, status),
	KEY respond_until (status, respond_until)
);

# The people of a proposal. In an anonymous call, person is 0 and identity holds the uid of the person encrypted, so
# the proposal does not lead to anyone until the jury has finished; lookup finds the proposals of a person without
# decrypting, see Identities. No TCA: the backend does not show these records.
CREATE TABLE tx_twevents_proposal_person (
	uid int(10) unsigned NOT NULL auto_increment,
	proposal int(10) unsigned DEFAULT '0' NOT NULL,
	person int(10) unsigned DEFAULT '0' NOT NULL,
	identity text,
	lookup varchar(64) DEFAULT '' NOT NULL,
	role varchar(16) DEFAULT 'submitter' NOT NULL,
	crdate int(10) unsigned DEFAULT '0' NOT NULL,
	PRIMARY KEY (uid),
	KEY proposal (proposal),
	KEY lookup (lookup)
);

CREATE TABLE tt_content (
	# A point in time of the event on the page and its edge, such as "tickets.start", see MilestoneItems
	tx_twevents_visible_from varchar(64) DEFAULT '' NOT NULL,
	tx_twevents_visible_until varchar(64) DEFAULT '' NOT NULL
);

CREATE TABLE tx_twevents_rating (
	uid int(10) unsigned NOT NULL auto_increment,
	proposal int(10) unsigned DEFAULT '0' NOT NULL,
	person int(10) unsigned DEFAULT '0' NOT NULL,
	# 1 to 10, and the position on the two axes of the map, also 1 to 10
	rating tinyint(3) unsigned DEFAULT '0' NOT NULL,
	axis_x tinyint(3) unsigned DEFAULT '0' NOT NULL,
	axis_y tinyint(3) unsigned DEFAULT '0' NOT NULL,
	note text,
	crdate int(10) unsigned DEFAULT '0' NOT NULL,
	tstamp int(10) unsigned DEFAULT '0' NOT NULL,
	PRIMARY KEY (uid),
	UNIQUE KEY rating (proposal, person)
);

CREATE TABLE tx_twevents_juror (
	uid int(10) unsigned NOT NULL auto_increment,
	call_uid int(10) unsigned DEFAULT '0' NOT NULL,
	person int(10) unsigned DEFAULT '0' NOT NULL,
	# When the member finished rating, which cannot be undone
	finished int(10) unsigned DEFAULT '0' NOT NULL,
	PRIMARY KEY (uid),
	UNIQUE KEY juror (call_uid, person)
);
