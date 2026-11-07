// Types one fake test against the local API, so leaderboard-live.html has
// something to show. It writes to the dev database. Run it outside Sail:
//   TOKEN=<a user's API token> node dev-tools/finish-test.mjs
const headers = {
    Authorization: `Bearer ${process.env.TOKEN}`,
    'Content-Type': 'application/json',
    Accept: 'application/json',
};

const post = (path, body = {}) =>
    fetch(`http://localhost/api/v1${path}`, { method: 'POST', headers, body: JSON.stringify(body) }).then((response) => response.json());

const { data: { id, words } } = await post('/tests', { duration: 15 });
await post(`/tests/${id}/start`);

const keystrokes = [];
let time = 0;

for (const key of words.flatMap((word) => [...word, ' '])) {
    if (time > 14800) {
        break;
    }

    keystrokes.push({ k: key, t: Math.round(time) });
    time += 170 + Math.random() * 120;
}

await new Promise((resolve) => setTimeout(resolve, 14500));

console.log(await post(`/tests/${id}/finish`, { keystrokes }));
