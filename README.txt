Quick start:
1) Local test (optional):
   - docker compose up --build
   - Open http://localhost:8080/setWebhook  (after you put a public tunnel like ngrok to forward to localhost)
2) Render.com deploy (Docker):
   - Create a new Web Service from this repo (uses Dockerfile).
   - Set Environment Variables (optional overrides):
       BOT_TOKEN=8414663284:AAExqnEn6L8dy5GKB0P3Wnv3rIBvAa5CoLY
       CHANNEL1_USERNAME=doraemon_movies_in_hindii
       CHANNEL2_USERNAME=jackie_chan_adventures_in_hindi
       CONTACT_URL=https://t.me/rk_production_house
   - After service is live, open: https://<your-render-host>/setWebhook
     That registers this URL as the Telegram webhook.
3) In Telegram, talk to your bot and send /start.
Notes:
   - users.json will store minimal user status. The Dockerfile ensures it is writable by Apache.
   - Buttons layout: row1 = [Channel 1, Channel 2], row2 = [Try again].
   - After the bot verifies you're a member of both channels, it sends a Contact button.
