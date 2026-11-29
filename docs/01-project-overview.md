# Project Overview

## Purpose
Build an integrated driving-school website and operational application for Sri Shiridi Sai Driving School. Support admissions, training delivery, course validity and completion, schedule management, payments, documents, road-safety learning, student self-service and public marketing content.

## Product surfaces
- Public Website: prospective learners, information and enquiries.
- Admin Panel: system, catalog, content, templates, oversight, settings and authorization.
- Instructor Panel: operational admissions, training schedules, attendance, payments as permitted, documents and reports.
- Student Portal: course progress, schedule, reschedule requests, financial view, documents, learning and notifications.

## Roles
Admin, Instructor and Student only. Design authorization around explicit permissions and ownership checks.

## Scope principles
- Launch with a simple instructor/student operational workflow while designing the data model to support historical enrollments and future growth.
- Student may have multiple enrollments over time; each enrollment is a distinct historical record.
- The design should be maintainable, secure, responsive, accessible and auditable.
- Online payments are not a launch requirement; don't preclude future integration.

## Out of scope unless later approved
Microservices, online payment gateway launch integration, and any new role beyond the three specified.
