const WebSocket = require('ws');

const wss = new WebSocket.Server({ port: 8080 });

console.log('WebSocket server started on port 8080...');

let gameState = 'waiting';
let multiplier = 1.00;
let gameInterval;

function runGameRound() {
    gameState = 'running';
    multiplier = 1.00;
    console.log('New round started!');

    broadcast(JSON.stringify({ type: 'game_start' }));

    gameInterval = setInterval(() => {
        multiplier += 0.01;
        broadcast(JSON.stringify({
            type: 'multiplier_update',
            value: multiplier.toFixed(2)
        }));

        if (Math.random() < 0.01) {
            clearInterval(gameInterval);
            gameState = 'busted';
            console.log(`Round busted at ${multiplier.toFixed(2)}x`);
            broadcast(JSON.stringify({
                type: 'game_busted',
                value: multiplier.toFixed(2)
            }));

            setTimeout(startGameCycle, 5000);
        }

    }, 100);
}

function broadcast(data) {
    wss.clients.forEach(client => {
        if (client.readyState === WebSocket.OPEN) {
            client.send(data);
        }
    });
}

function startGameCycle() {
    console.log('Waiting for the next round...');
    broadcast(JSON.stringify({ type: 'waiting_next_round' }));
    setTimeout(runGameRound, 5000);
}

wss.on('connection', ws => {
    console.log('Client connected');

    ws.on('message', message => {
        console.log(`Received message: ${message}`);
    });

    ws.on('close', () => {
        console.log('Client disconnected');
    });
});

startGameCycle();