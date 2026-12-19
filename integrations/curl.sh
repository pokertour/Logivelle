curl -i --max-time 5 "$LOGIVELLE_URL/api/v1/events" \
  -H "Authorization: Bearer $LOGIVELLE_KEY" \
  -H 'Content-Type: application/json' \
  -d '{"message":"Logivelle connection test","level":"info"}'
