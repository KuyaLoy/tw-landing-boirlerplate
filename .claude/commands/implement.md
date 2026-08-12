---
description: Build a section from a Figma URL. Usage `/implement <figma-url>`. Auto-loads the implement-figma-frame skill which fetches the design via Figma MCP and delegates to the frontend-builder agent.
---

# /implement <figma-url> [optional: into <target-file>]

Quick shortcut for building a section from a Figma URL. Equivalent to:

> "Implement this section: $ARGUMENTS"

The `implement-figma-frame` skill auto-loads, fetches the design via Figma MCP, and the `frontend-builder` agent writes the markup.

## Examples

```
/implement https://www.figma.com/file/ABC/...?node-id=5220-8901
/implement https://www.figma.com/design/XYZ/...?node-id=5220-9097 into partials/three-ways.php
/implement <desktop-url> <mobile-url>     # merges desktop + mobile
```
