import { createRequire } from "node:module";
import path from "node:path";
import { pathToFileURL } from "node:url";

// Modules installes par tools/lint.sh hors du depot (pas de package.json) : charges par leur chemin.
const modules = process.env.LINT_MODULES;
if (!modules) throw new Error("Lancer le lint par tools/lint.sh");
const require = createRequire(path.join(modules, "noop.js"));
const load = async (name) => (await import(pathToFileURL(require.resolve(name)).href)).default;

const js = await load("@eslint/js");
const globals = await load("globals");
const html = await load("@html-eslint/eslint-plugin");
const htmlParser = await load("@html-eslint/parser");

export default [
  { ignores: ["tools/.cache/**", "assets/vendor/**", "src/model/address/ileDeFranceOutline.js"] },
  {
    files: ["**/*.js", "**/*.mjs"],
    ...js.configs.recommended,
    languageOptions: { ecmaVersion: 2022, sourceType: "module", globals: { ...globals.browser } },
    rules: {
      ...js.configs.recommended.rules,
      eqeqeq: ["error", "always"],
      "no-var": "error",
      "prefer-const": "error",
      "no-console": ["error", { allow: ["warn", "error"] }],
      "no-unused-vars": ["error", { argsIgnorePattern: "^_", caughtErrors: "none" }],
      "no-implicit-coercion": "error",
      "no-param-reassign": "error",
      "no-shadow": "error",
      "object-shorthand": "error",
      "prefer-template": "error",
    },
  },
  { files: ["src/config.local*.js"], languageOptions: { sourceType: "script" } },
  { files: ["tests/**/*.js", "tests/**/*.mjs", "eslint.config.mjs"], languageOptions: { globals: { ...globals.node } } },
  {
    files: ["**/*.html"],
    plugins: { "@html-eslint": html },
    languageOptions: { parser: htmlParser },
    rules: {
      "@html-eslint/require-lang": "error",
      "@html-eslint/require-title": "error",
      "@html-eslint/require-img-alt": "error",
      "@html-eslint/require-button-type": "error",
      "@html-eslint/require-closing-tags": ["error", { selfClosing: "never" }],
      "@html-eslint/no-duplicate-id": "error",
      "@html-eslint/no-duplicate-attrs": "error",
      "@html-eslint/no-positive-tabindex": "error",
      "@html-eslint/no-accesskey-attrs": "error",
      "@html-eslint/no-obsolete-tags": "error",
      "@html-eslint/no-inline-styles": "error",
      "@html-eslint/no-target-blank": "error",
      "@html-eslint/require-li-container": "error",
      "@html-eslint/require-input-label": "error",
      "@html-eslint/no-abstract-roles": "error",
      "@html-eslint/no-aria-hidden-body": "error",
      "@html-eslint/no-heading-inside-button": "error",
    },
  },
];
