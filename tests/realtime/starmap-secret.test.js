import assert from "node:assert/strict";
import { createHmac } from "node:crypto";
import { test } from "node:test";
import { realtimeSecret } from "../../realtime/starmap-secret.js";
import { verifyToken } from "../../realtime/starmap-token.js";

const secret = "1234567890abcdef".repeat(4);
const override = "fedcba0987654321".repeat(4);

test("missing secrets, distributed defaults and database-name fallbacks are rejected", () => {
	for (const value of [null, undefined, "", "the key to encrypt map data", "stu", 123, "a".repeat(31), " ".repeat(64)]) {
		assert.throws(() => realtimeSecret({ game: { map: { encryptionKey: value } }, db: { database: "stu" } }, {}));
	}
	assert.throws(() => realtimeSecret({ db: { database: "stu" } }, {}));
});

test("dedicated configured and environment keys use the same explicit precedence", () => {
	assert.equal(realtimeSecret({ game: { map: { encryptionKey: secret } } }, {}), secret);
	assert.equal(realtimeSecret({ game: { map: { encryptionKey: secret } } }, { STU_REALTIME_SECRET: override }), override);
	assert.throws(() => realtimeSecret({ game: { map: { encryptionKey: secret } } }, { STU_REALTIME_SECRET: "" }));
});

test("known database keys cannot be used as signing material", () => {
	assert.throws(() => realtimeSecret({ game: { map: { encryptionKey: secret } }, db: { database: secret } }, {}));
	assert.throws(() => realtimeSecret({ db: { database: secret } }, { STU_REALTIME_SECRET: secret }));
});

test("separate starmap keys isolate instances with the same map images", () => {
	const map = { encryptionKey: secret };
	const first = realtimeSecret({ game: { map }, realtime: { redisNamespace: "primary" } }, {});
	const config = { game: { map }, realtime: { secret: override } };
	const second = realtimeSecret(config, {});
	assert.equal(second, override);
	assert.equal(realtimeSecret(config, { STU_REALTIME_SECRET: secret }), secret);
	const payload = Buffer.from(JSON.stringify({ userId: 12, layerId: 7, exp: Math.floor(Date.now() / 1000) + 60 })).toString("base64url");
	for (const [own, other] of [[first, second], [second, first]]) {
		const token = payload + "." + createHmac("sha256", own).update(payload).digest("base64url");
		assert.equal(verifyToken(token, own).userId, 12);
		assert.throws(() => verifyToken(token, other), /invalid token signature/);
	}
});

test("an invalid configured starmap key never falls back to the shared map key", () => {
	for (const value of [null, "", false, 1, "x".repeat(31), " ".repeat(64)]) {
		assert.throws(() => realtimeSecret({ realtime: { secret: value }, game: { map: { encryptionKey: secret } } }, {}));
	}
});
