/**
 * Same matching logic as src/Support/LocationRules.php, for live updates in the editor.
 */

function ruleMatches( rule, ctx ) {
	let hit = false;
	if ( rule.param === 'post_type' ) {
		hit = ctx.post_type === rule.value;
	} else if ( rule.param === 'page_template' ) {
		hit = ( ctx.page_template || 'default' ) === rule.value;
	} else if ( rule.param === 'parent' ) {
		hit = Number( ctx.parent || 0 ) === Number( rule.value );
	} else if ( rule.param.startsWith( 'post:' ) ) {
		hit =
			Number( ctx.id || 0 ) === Number( rule.value ) &&
			ctx.post_type === rule.param.slice( 5 );
	} else if ( rule.param.startsWith( 'tax:' ) ) {
		const terms = ( ctx.terms?.[ rule.param.slice( 4 ) ] || [] ).map(
			Number
		);
		hit = terms.includes( Number( rule.value ) );
	}
	return rule.operator === '!=' ? ! hit : hit;
}

/** Empty rules match everything. */
export function matchesRules( groups, ctx ) {
	if ( ! groups || ! groups.length ) {
		return true;
	}
	return groups.some( ( group ) =>
		group.every( ( rule ) => ruleMatches( rule, ctx ) )
	);
}

/** The first style whose own rules match, else the site default. */
export function styleForContext( config, ctx ) {
	const match = ( config.styles || [] ).find(
		( s ) => s.rules?.length && matchesRules( s.rules, ctx )
	);
	return match ? match.id : null;
}
