FROM mcr.microsoft.com/playwright:v1.66.1-noble
WORKDIR /opt/leadova-browser
COPY package*.json ./
RUN npm ci --omit=dev
COPY inspect.mjs ./
USER pwuser
ENTRYPOINT ["node", "inspect.mjs"]
