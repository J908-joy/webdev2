# Project documentation

Final report material for **SPI 2301 — Web Application Development II**
(Kirinyaga University): the EliteCare Medical Hospital Management Portal.

Everything the semester-project brief asks for is here, in the order the brief
presents it. Every diagram is a real SVG file that can be embedded in Word, opened
in a browser or printed.

| # | Document | Brief section it satisfies |
| --- | --- | --- |
| 1 | [Project proposal](01-project-proposal.md) | Title, group members, problem statement, justification, objectives, methodology |
| 2 | [System analysis](02-analysis.md) | Functional and non-functional requirements, use cases, UML diagrams |
| 3 | [System design](03-system-design.md) | Flowcharts, ERD and schema, layouts and wireframes |
| 4 | [Development](04-development.md) | How the code meets every front-end, PHP and MySQL requirement |
| 5 | [Testing](05-testing.md) | Automated suite and 12 documented test cases |
| 6 | [User manual](06-user-manual.md) | Instructions for patients and administrators |
| 7 | [Deployment guide](07-deployment-guide.md) | XAMPP, free hosting, live link, post-deployment checklist |
| 8 | [Screenshots](08-screenshots-and-captions.md) | Capture list and ready-made figure captions |

## Diagrams

| Diagram | File | Used in |
| --- | --- | --- |
| ER diagram (crow's foot) | [`diagrams/erd.svg`](diagrams/erd.svg) | Design + analysis |
| UML use case diagram | [`diagrams/use-case.svg`](diagrams/use-case.svg) | Analysis |
| UML class / layer diagram | [`diagrams/class-diagram.svg`](diagrams/class-diagram.svg) | Analysis |
| UML activity diagram — booking | [`diagrams/activity-booking.svg`](diagrams/activity-booking.svg) | Analysis + design |
| UML sequence diagram — sign in | [`diagrams/sequence-login.svg`](diagrams/sequence-login.svg) | Analysis |
| System flowcharts (registration, booking, billing, reporting, request gate) | [`diagrams/flowcharts.svg`](diagrams/flowcharts.svg) | Design |
| Layout sketches / wireframes (desktop + mobile) | [`diagrams/wireframes.svg`](diagrams/wireframes.svg) | Design |

Open any `.svg` in a browser to view it, or drop it into Word with
*Insert → Pictures* (SVG is supported and stays sharp when printed).

## Before you submit — checklist

- [ ] Replace the placeholder group names and registration numbers in
      [01-project-proposal.md](01-project-proposal.md#12-group-members).
- [ ] Deploy, then paste the live URL into the proposal table and the READMEs.
- [ ] Take the screenshots listed in [08](08-screenshots-and-captions.md) and
      insert them under the captions provided.
- [ ] Re-run `php tests/run-tests.php` and paste the output if your marker wants
      evidence of a fresh run.
- [ ] Export this documentation as PDF (or paste it into your Word report).
