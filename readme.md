# Spiggle Invoices

[![Join the chat at https://gitter.im/spiggle-invoices/spiggle-invoices](https://badges.gitter.im/spiggle-invoices/spiggle-invoices.svg)](https://gitter.im/spiggle-invoices/spiggle-invoices?utm_source=badge&utm_medium=badge&utm_campaign=pr-badge&utm_content=badge)
Making invoicing rock since '05.

## Cloning
SpiggleInvoices using gitsubmodules to load the Zend Framework.  
When cloning the repository use the `--recursive` option to ensure that Zend is retrieved.  
`git clone --recursive git@github.com:spiggle-invoices/spiggle-invoices.git`

If a [non-release download](https://github.com/skillbobby/spiggle-invoices/archive/master.zip) of the SI code is taken from GitHub (instead of a recursive repo clone), then download the [Zend v1.11 library](https://github.com/dmelo/Zend-1.11/archive/27d7f1b3f45a436a9c795881db1d41689b8f9224.zip) manually and expand it into the `library/Zend` folder.

## Downloads
* Bleeding Edge Code: [SI Git Master](https://github.com/skillbobby/spiggle-invoices/archive/master.zip) (.zip)
* Latest Beta Release: [2013.1 beta 8](https://github.com/skillbobby/spiggle-invoices/archive/2013.1.beta.8.tar.gz) (tar.gz)
* Latest Stable Release: [2011.1](https://bitbucket.org/spiggle-invoices/spiggle-invoices/downloads/spiggle-invoices.2011.1.zip) (.zip)

**Note**: It is advised to use the Bleeding Edge Code as that has been stable for quite some time now.

## Documentation
* Installation: https://github.com/skillbobby/spiggle-invoices/install
* Frequently Asked Questions: https://github.com/skillbobby/spiggle-invoices/wiki/faqs
* Help: https://github.com/skillbobby/spiggle-invoices/help

## Schema
* The Entity Relationship Diagram for SI is available in the <b>databases/mysql folder</b>
* [ERD Schema with Primary and Foreign Keys](https://github.com/apmuthu/spiggle-invoices/raw/master/databases/mysql/SI_Schema_2013.1.beta.5.1_PKFK.png)

## About
* Spiggle Invoices is released under the GPL v3 license - refer license.txt for details
* For installation instructions refer: https://github.com/skillbobby/spiggle-invoices/install
* For any other help or comments jump on our website or post on the forum at https://github.com/skillbobby/spiggle-invoices/forum

## Get Involved
* Developer Discussion: [Spiggle Invoices Google+ Community](https://plus.google.com/communities/102476804981627142204)
* Developer Mailing List: [Spiggle Invoices Google Groups](https://groups.google.com/forum/#!forum/spiggle-invoices)

We also have a mailing list for tracking commit activity. This is hosted on Google Groups. You can find it here: https://groups.google.com/forum/?fromgroups#!forum/spiggle-invoices-trac

* [SI on Docker](https://github.com/justinkelly/docker-spiggle-invoices)

## Translations
We are proud that SpiggleInvoices is currently available in 41 different languages but we would love for that number to be even bigger!

If you would like to help translate SpiggleInvoices into your language check out our [translation project](https://www.transifex.com/projects/p/SpiggleInvoices/). Download updated and additional languages only if logged in there.

For more information refer: [github.com/skillbobby/spiggle-invoices/translate](https://github.com/skillbobby/spiggle-invoices/translate)


## Reporting Bugs
Please use the issue tracker on GitHub when reporting bugs.
https://github.com/skillbobby/spiggle-invoices/issues

**Developers**: There are still a number of open issues on the old Google Code issue tracker if you are looking for something to fix. http://code.google.com/p/spiggle-invoices/issues/list

## Known Issues
* **Heart Internet Users** -- There is currently an issue with exporting invoices to PDF. Images are not currently being rendered in the PDF. We are working on resolving this issue but unfortunately we do not yet have a fix. We recommend that you use a different hosting service if you need to export PDF invoices.
