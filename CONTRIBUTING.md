# Contributing Guidelines

Thank you for your interest in contributing to our project. Whether it's a bug report, new feature, correction, or additional
documentation, we greatly value feedback and contributions from our community.

Please read through this document before submitting any issues or pull requests to ensure we have all the necessary
information to effectively respond to your bug report or contribution.


## Reporting Bugs/Feature Requests

We welcome you to use the GitHub issue tracker to report bugs or suggest features.

When filing an issue, please check existing open, or recently closed, issues to make sure somebody else hasn't already
reported the issue. Please try to include as much information as you can. Details like these are incredibly useful:

* A reproducible test case or series of steps
* The version of our code being used
* Any modifications you've made relevant to the bug
* Anything unusual about your environment or deployment


## Contributing via Pull Requests
Contributions via pull requests are much appreciated. Before sending us a pull request, please ensure that:

1. You are working against the latest source on the *main* branch.
2. You check existing open, and recently merged, pull requests to make sure someone else hasn't addressed the problem already.
3. You open an issue to discuss any significant work - we would hate for your time to be wasted.

To send us a pull request, please:

1. Fork the repository.
2. Modify the source; please focus on the specific change you are contributing. If you also reformat all the code, it will be hard for us to focus on your change.
3. Ensure local tests pass.
4. Commit to your fork using clear commit messages.
5. Send us a pull request, answering any default questions in the pull request interface.
6. Pay attention to any automated CI failures reported in the pull request, and stay involved in the conversation.

GitHub provides additional document on [forking a repository](https://help.github.com/articles/fork-a-repo/) and
[creating a pull request](https://help.github.com/articles/creating-a-pull-request/).


## Changelog entries
Every pull request adds one file to `.changes/nextrelease/`. Run `composer changelog:add` (or `make changelog-add`) and
answer the prompts, or pass `--type`, `--packages` and `--description`. The file is named after your branch and holds:

```json
{
    "type": "bugfix",
    "packages": ["core", "http"],
    "description": "Fix the retry delay for throttled responses."
}
```

* `type` is one of `breaking`, `feature`, `enhancement`, `api-change`, `bugfix`, `docs` or `misc`.
* `packages` lists names from `tools/split/packages.map` without the vendor (`core`, `protocol-aws`), or `["*"]` for all.
* `description` is one sentence for the release notes.

All packages share one version. At release time a maintainer runs `composer changelog:compile -- <version>`, which writes
`CHANGELOG.md` and the `CHANGELOG.md` of each affected package, merges the entries into `.changes/<version>`, and
deletes `.changes/nextrelease/`, which exists again when the next entry is added. A pull request that needs no
entry gets the `no-changelog` label from a maintainer; the check ignores the label when anyone else applied it.


## Finding contributions to work on
Looking at the existing issues is a great way to find something to contribute on. As our projects, by default, use the default GitHub issue labels (enhancement/bug/duplicate/help wanted/invalid/question/wontfix), looking at any 'help wanted' issues is a great place to start.


## Code of Conduct
This project has adopted the [Amazon Open Source Code of Conduct](https://aws.github.io/code-of-conduct).
For more information see the [Code of Conduct FAQ](https://aws.github.io/code-of-conduct-faq) or contact
opensource-codeofconduct@amazon.com with any additional questions or comments.


## Security issue notifications
If you discover a potential security issue, follow the instructions in our
[security policy](SECURITY.md). Please do **not** create a public GitHub issue.


## Licensing

See the [LICENSE](LICENSE) file for our project's licensing. We will ask you to confirm the licensing of your contribution.
