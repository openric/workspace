---
title: The graph explorer
category: Federation and open data
order: 70
routes: discover.explore, sparql
heratio: graph-explorer-user-guide.md
---

# The graph explorer

Searching finds records by their words. The graph explorer finds them by their relations: every series created by a member of a given family, every place a body was active in, every record that concerns a place and was accumulated by a given office. It is Sparnatural, the visual query builder FranceArchives and the Archives nationales use over RiC-O.

It is at `/discover/explore`, where the institution has the graph switched on.

## Building a question

1. Choose what you are looking for, such as **record**.
2. Choose what it is joined to, such as **person**, and how, such as **has creator**.
3. Narrow that, such as by a name, or a date.
4. Add more joins to go further, such as a person who **is or was member of** an **organisation**.
5. Press **Search**. The answer appears below as a table of names, each opening its page; where nothing answers, the page says so. Up to 100 answers are shown. The eye beside a choice shows or hides it in the answer.

**Start again** clears the question. Or press one of the questions above the builder, which is answered at once; only those the published graph can answer are shown.

The kinds of entity and the joins between them come from the OpenRiC shapes and the Workspace's relation types, and only those the published graph holds are offered, brought up to date each hour. The kinds have plain names: an organisation is a `rico:CorporateBody`; a collection, series or file is a `rico:RecordSet`.

## By keyboard

Every choice in the builder can be reached with Tab and pressed with Enter or Space. After a choice, the focus moves on to the next list. Once the link between the two kinds is chosen, the focus goes to **Any**: press it to take every value, or Tab to the field beside it to type a name. Then the focus goes to **Search**. The eye, **Remove** and **Options** are buttons as well.

## SPARQL

Sparnatural writes a SPARQL query, and sends it to the institution's SPARQL endpoint, `/sparql`. Anyone can send their own queries there too, from any tool: SELECT, ASK, CONSTRUCT and DESCRIBE, answered within a time limit. An update is refused. So is a query with SERVICE, which would have the store ask another endpoint: the endpoint answers from the institution's own data only.

## What it holds

The endpoint and the explorer read a store of the institution's published RiC-O, one graph for each published entity, brought up to date every few minutes. A draft is never in it, and an entity withdrawn leaves it.

## Switching it on

The graph needs an Apache Jena Fuseki server, which an operator sets up; see the installation guide. Until then, the explorer says the graph is not yet open.
