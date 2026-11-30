---
description: "Use a value generator to fill a field with fake data once, and use a dynamic variable to get a new value every time you send a request."
---

# Value generators and variables

Use a value generator to fill a field with fake data once, and use a dynamic variable to get a new value every time you send a request.

## Insert a generated value

Generators work in the value field of headers, query parameters, and Form Data and Form URL Encoded rows.

<Steps>

1. Click into a value field.
2. Click the generator button at the end of the row, or press `Shift` twice.
3. Search by name or pick a category.
4. Press `Enter` or click a generator to insert the value.

</Steps>

![Value generator](../../assets/value-generator.png)

A generated value is plain text. It does not change when you send the request again.

## Dynamic variables

A dynamic variable is written with single braces and a dollar sign, such as `{$uuid}`. Nimbus creates a new value each time you send the request. A variable used several times in one request has the same value everywhere in that request.

| Variable | Value |
| --- | --- |
| `{$uuid}` | A random UUID. |
| `{$timestamp}` | A Unix timestamp. |
| `{$isoDate}` | An ISO 8601 date and time. |
| `{$randomInt}` | A random integer. |
| `{$email}` | A random email address. |

Dynamic variables work in the same places as environment variables. In a JSON body, a dynamic variable is a valid value even without quotes, for example `{ "id": {$uuid} }`.

### Get suggestions while you type

- Type `{{` in an input or an editor to see your environment variables.
- Type `{$` to see the dynamic variables. Each entry shows a sample value.

![Suggestions for dynamic variables](../../assets/dynamic-variable-suggestions.png)

Environment variables use a different syntax, `{{ name }}`, and come from the active environment. See [Environments](/guide/send-requests/environments).

## Related pages

- [Global headers](/guide/send-requests/global-headers)
- [Schema and auto-fill](/guide/send-requests/schema-and-auto-fill)
