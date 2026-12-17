/** Cost in US dollars, with more decimals for small amounts. */
export const formatCost = ( value ) =>
	'$' + ( value < 0.1 ? value.toFixed( 3 ) : value.toFixed( 2 ) );
