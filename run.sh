#!/bin/bash
# Stop script and background processes on Ctrl+C
trap 'echo "Stopping servers..."; kill $PHP_PID $VUE_PID; exit' SIGINT SIGTERM

echo "=============================================="
echo "🚀 Starting Antigravity Tasks Prototype"
echo "=============================================="

# 1. Start PHP API Backend
echo "👉 Starting PHP Backend at http://localhost:8000..."
php -S localhost:8000 -t ./backend > /dev/null 2>&1 &
PHP_PID=$!

# Wait a brief moment for PHP to bind
sleep 1

# Check if PHP is running
if ! kill -0 $PHP_PID >/dev/null 2>&1; then
    echo "❌ Failed to start PHP server. Check if port 8000 is occupied."
    exit 1
fi

# 2. Start Vue 3 Frontend
echo "👉 Starting Vue Frontend at http://localhost:5173..."
npm --prefix ./frontend run dev &
VUE_PID=$!

echo ""
echo "✨ Both servers are running!"
echo "   - Frontend UI:  http://localhost:5173"
echo "   - API Backend:  http://localhost:8000"
echo "   - Tasks Dir:    ./data/tasks/"
echo "   - Mock Emails:  ./data/mock_emails.json"
echo ""
echo "Press [Ctrl + C] to stop all servers."
echo "=============================================="

# Keep script alive
wait $PHP_PID $VUE_PID
