# Subdomains

People give their server a name such as `survival.example.com`, and players join with that instead of an address with a port.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The page Subdomains of the server Survival with a name that works](art/page.webp)

## What you get

**For the people with a server**, a page "Subdomains" and a line on the Network page:

- Choose a domain, type a name, see at once whether it is free, create it, copy it.
- See whether the name answers already. The page asks the name servers of the domain directly, so nobody waits for an old "there is no such name".
- Let a name lead to another allocation of the server, or remove it.
- When the main address of the server changes, the name goes along.

**For the owner**, Admin, Subdomains:

- As many domains as you like, each at its own DNS provider: **Cloudflare, deSEC, Hetzner, bunny.net, DigitalOcean, Porkbun, OVHcloud (Europe) and PowerDNS**.
- A guide to the key with the least rights, and a test before anything is saved. It finds the domain, reads, makes one record and removes it, and says which right is missing.
  Should the test record not go away, its name is shown and Subdomains keeps trying to remove it.
- One button that takes every record away, for the day you no longer want them.
- All names in one list with search, what is wrong with each, and a button to try again or remove.

### Which games need no port

| Game | |
| --- | --- |
| Minecraft Java, TeamSpeak 3, Mumble, FiveM and RedM, Factorio, Vintage Story | They look the port up by themselves (an SRV record). People type only the name. |
| Minecraft Bedrock, Rust, everything else | They do not. People type `name:port`, unless the server is on the usual port of the game. The page says so and copies it that way. |

The name of the egg decides which game it is. On the page of an egg (Admin, Eggs) you can say it yourself.

## Every feature in pictures

### Add a domain, with the key tried first

The test finds the domain, reads it, makes one record and removes it again. When a right is missing, it says which one.

![The dialog to add a domain: the key may only read, so making a record fails](art/connect.webp)

### Decide who gets names, and which

For each domain: who may use it, how many names a server has, which names are blocked, and where the records lead.

![The settings of example.com](art/rules.webp)

### Choose a name

Type a name and see at once whether it is free. The page says whether people have to type the port, and afterwards whether the name answers.

![A new name, survival.example.com, which is free](art/create.webp)

### Remove a name

Removing asks first.

![The question before a name is removed](art/remove.webp)

### See every name on your panel

All names in one list with search, and one button that takes every record away.

![The page of the owner with the domain and all names](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page of a server in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The page on a phone">

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/subdomains/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/subdomains

The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Then add your first domain under Admin, Subdomains.

## Settings

For each domain:

| Setting | At the start | |
| --- | --- | --- |
| People can make new names | on | Off: the names that exist go on working |
| Eggs, nodes | all | Only servers with these |
| Names for each server | 1 | 0: no limit |
| Characters | 3 to 32 | |
| Letters of every language | off | Names in Arabic, Cyrillic, with accents. Letters that imitate another name are refused |
| Block names that look official | on | `www`, `mail`, `admin`, `panel`, `api` and more, also as `4dmin` or `node3` |
| More blocked words | none | `*` stands for anything |
| Own rule | none | A regular expression for the whole name |
| Public address of a node | none | For servers whose own address is private, behind NAT |
| Time to live | 300 seconds | Never less than the provider allows |
| Take names of suspended servers offline | on | They stay reserved and come back |

A name leads to the alias of the allocation if that is a host name or a public address, else to its IP, else to the public address of the node.

## Rights

| Right | |
| --- | --- |
| `ext.subdomains.view` | See the names |
| `ext.subdomains.create` | Make one |
| `ext.subdomains.update` | Let one lead to another address, together with the panel's right to see allocations |
| `ext.subdomains.delete` | Remove one |

Domains and their keys are only for administrators. Keys are stored encrypted and never shown again. Every change is in the activity log, without keys.

## What leaves your panel

Only what is needed for the records, only to the provider you chose, only from the panel and never from a browser:

- The key, the names, the addresses they lead to and the port. At Cloudflare, Porkbun, Hetzner and bunny.net also a note such as "Bloxent Subdomains, name 12, 5f0c..." at each record.
- `api.cloudflare.com`, `desec.io`, `api.hetzner.cloud`, `api.bunny.net`, `api.digitalocean.com`, `api.porkbun.com`, `eu.api.ovh.com`, or the address of your PowerDNS. That address needs `https`, because the key may do everything there. `http` works only for a server on the
  same machine (`localhost`, `127.0.0.1`, `host.docker.internal`) and only after you allowed it: the key is then sent as readable text.
- DNS questions to the name servers of your domain while somebody looks at a page.

Names in DNS are public. Anybody can see where they lead.

## Good to know

- **Records that others made are never changed or removed.** Subdomains writes down each record before it makes it and touches no other. If something stands in the way, it says so and waits.
- **When an answer of the provider gets lost,** it is not clear whether a record was made. At Cloudflare, Porkbun, Hetzner and bunny.net the note at the record settles it. deSEC, DigitalOcean, OVHcloud
  and PowerDNS keep no such note: if a record like it is there afterwards, nothing is touched and you are asked under Admin, Subdomains whether it is ours.
- deSEC and PowerDNS have no numbers for records either. If you delete a record of Subdomains there and make exactly the same one again by hand, it counts as the record of Subdomains.
- **It puts itself right.** Every minute it looks for servers that changed, were deleted or moved. Every six hours it compares all records with the provider. If the provider does not answer, it waits and goes on later.
- **Two people, one name:** the first one gets it.
- **It was tested against copies of the provider APIs made from their documentation, not against the real ones.** Please test your key and one name before you tell people.
  For Porkbun the documentation does not say exactly how an SRV record is written.
- An SRV record does not hide an address. For Cloudflare the records are made as "DNS only", as their proxy does not carry game traffic.
- deSEC allows few changes: about 15 a minute and 300 a day for each domain, and 900 seconds as the shortest time to live on most domains. A panel with many new names a day needs another provider.
- OVHcloud does not give a list with all records, so the comparison asks for each name.
- A copy of your panel with the same database, for example for trying things out, would look after the same records. Take the domains out of the copy first.
- The provider pages in the guide are in English, as the providers name their buttons.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/bloxent/languages); the pages of this extension do not.

## Remove it

    blx remove subdomains

This deletes the keys, the names and every table from the panel, but the DNS records stay at your provider, so that people still reach their servers. If they should go too, press
"Take all records away" under Admin, Subdomains first. It says how many there are and asks before it starts, goes on in the background and shows what the provider did not let it remove.
New names are switched off meanwhile. Wait until the page says that no record is left.

`blx off subdomains` deletes nothing: the names go on working, but no longer follow changes. Do not remove the extension while it is off, or its tables with the encrypted keys stay
in the database. Switch it on first.

## Build it yourself

    blx dev

`tests/up.sh <panel>` starts the pretended providers beside a test panel and points it to them, `tests/run.sh <panel> units`, `providers` and `panel` run the tests,
`tests/down.sh <panel>` puts the panel back. Never do this with a panel in use.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
