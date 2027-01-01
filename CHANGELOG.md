# Changelog

## 1.1.0

- bunny.net as a provider

## 1.0.5

- Boxes, fields and state colours follow the design of the panel, so every page looks like one piece.

## 1.0.4

- A domain whose key is missing in the database, such as after a copy was brought back, says that its key is not known instead of leaving a failure in the log

## 1.0.3

- Byteprint is called Bloxent now, and its command `byp` is `blx`. Only the name changes: your settings and your data stay as they are
- The line "Bloxent by Zrzur" stands on every page of this extension and has to stay: without it the extensions of Bloxent stop until it is back. The panel goes on, and nothing is deleted or sent
- A fingerprint of its own shows that the extension is ours
- The short record that a test of a key makes and takes away again begins with `bloxent-test`

## 1.0.2

- The settings of a domain have a way back at their top, and the browser's back button leads to the domains instead of leaving the page.
- The question about unsaved changes is asked in your language.
- Every page of the panel starts faster: the addresses of Subdomains are only read when somebody asks for them

## 1.0.1

- A wrong OVHcloud key is reported as a wrong key, not as missing rights

## 1.0.0

- First version: names for servers on Cloudflare, deSEC, Hetzner, DigitalOcean, Porkbun, OVHcloud and PowerDNS
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour
