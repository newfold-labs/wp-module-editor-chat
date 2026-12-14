module.exports = (ctx) => ({
	ident: "postcss",
	sourceMap: ctx.env !== "production",
	plugins: [
		(css) => {
			css.walkRules((rule) => {
				// Remove global rules like * and ::backdrop.
				if (rule.selector.startsWith("*") || rule.selector.startsWith("::backdrop")) {
					rule.remove();
				}
			});
		},
		require("autoprefixer")({ grid: true }),
		ctx.env === "production" &&
			require("cssnano")({
				// cssnano 10+: the default preset runs implicitly; plugin settings go under `options`.
				options: {
					discardComments: {
						removeAll: true,
					},
				},
			}),
	],
});
