const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { extractIata, delayMinutes } = require( '../../assets/js/checker.js' );

test( 'extractIata reads a bare code in any case', () => {
	assert.equal( extractIata( 'tbs' ), 'TBS' );
	assert.equal( extractIata( '  TBS ' ), 'TBS' );
} );

test( 'extractIata reads the code from a picked datalist label', () => {
	assert.equal( extractIata( 'TBS – Tbilisi International Airport, Tbilisi (GE)' ), 'TBS' );
} );

test( 'extractIata rejects partial codes', () => {
	assert.equal( extractIata( 'Tb' ), null );
	assert.equal( extractIata( '' ), null );
} );

test( 'extractIata does not turn a city name into a code', () => {
	assert.equal( extractIata( 'Las Palmas' ), null ); // Not LAS (Las Vegas).
	assert.equal( extractIata( 'San Francisco' ), null ); // Not SAN (San Diego).
	assert.equal( extractIata( 'Los Angeles' ), null ); // Not LOS (Lagos).
	assert.equal( extractIata( 'Tbilisi' ), null );
} );

test( 'delayMinutes adds hours and minutes', () => {
	assert.equal( delayMinutes( '3', '20' ), 200 );
	assert.equal( delayMinutes( '', '' ), 0 );
	assert.equal( delayMinutes( '72', '0' ), 4320 );
} );

test( 'delayMinutes keeps minutes over 59 instead of capping them', () => {
	assert.equal( delayMinutes( '0', '200' ), 200 );
} );

test( 'delayMinutes rejects impossible delays', () => {
	assert.equal( delayMinutes( '72', '1' ), null ); // Over the 72-hour limit the server accepts.
	assert.equal( delayMinutes( '-1', '0' ), null );
	assert.equal( delayMinutes( 'abc', '0' ), null );
	assert.equal( delayMinutes( '1.5', '0' ), null );
} );
