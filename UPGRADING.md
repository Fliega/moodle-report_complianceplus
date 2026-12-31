# Upgrading

Notes for administrators and developers. Changes for users are in the [changelog](CHANGELOG.md).

## 1.0.0

First release. Nothing to upgrade.

### For developers

- Classes in `classes/local` are internal and can change in any release. Exceptions are `field` and the hook
  `\report_complianceplus\hook\collect_fields`, which other plugins use to add columns.
- The format of webhooks and their signature is described in the [guide](docs/GUIDE.md#webhooks). New keys can be added to the
  body. Existing keys keep their name and meaning.
