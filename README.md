# AI Course Information

Release: 1.1.3
Component: mod_courseinfo

## Summary
AI Course Information adds a learner-facing course information page to a Moodle course, written by AI from the course's own structure and activities.

## Description
Teachers add the activity to a course and click Generate. The plugin scans the course (sections, activities and their descriptions) and sends that structure to the LMS Labs service, which writes a structured course guide: course overview, entry requirements, mode of delivery, duration, assessment, a step-by-step completion guide, learner support, fees and refunds, and other sections an RTO or training provider normally publishes. Teachers can edit any box, add their own boxes, change the colours and print the page.

Learners read the page and can acknowledge that they have read it. Teachers see how many learners have acknowledged it.

## Features
- One-click course information page built from the real course content.
- Step-by-step completion guide listing every activity with an estimated time.
- Edit, add or remove boxes; change the hero and box colours.
- Print-friendly version that uses the site's own styles.
- Learner acknowledgement with date, IP address and browser for audit.
- Works with AI Course Builder, which can pass the unit outcomes and teaching context.

## Requirements
- Moodle 4.0 to 5.3.
- An LMS Labs account (Site ID and API key from lms-labs.com), entered in the plugin settings or in LMS Labs Central Config (local_aiconfig). Generating a page uses LMS Labs credits; viewing and acknowledging it does not.

## Privacy
- Stored in Moodle: learner acknowledgements (user, time, IP address, browser). Exported and deleted through Moodle's privacy API.
- Sent to lms-labs.com when a teacher generates the page: course name, sections, activity names and descriptions, and the site support email. No learner data is sent.

## Installation
Install the release ZIP through Site administration > Plugins > Install plugins, then complete the upgrade. Add "AI Course Information" to a course as an activity.

## Support
- Documentation: https://lms-labs.com/docs/course-information
- Issues: https://github.com/lmshostingservices/moodle-mod_courseinfo/issues

## Licence
GNU GPL v3 or later.
