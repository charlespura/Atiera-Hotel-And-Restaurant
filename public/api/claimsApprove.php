
<!DO
require_once __DIR__ . '/../../app/Support/navigation.php';
CTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Mark Claim as Paid (Local Test)</title>
  <script>
    async function markAsPaid() {
      const claimId = document.getElementById('claim_id').value.trim();
      const paidBy = document.getElementById('paid_by').value.trim();

      if (!claimId) {
        alert("Please enter a Claim ID");
        return;
      }

      const formData = new URLSearchParams();
      formData.append("claim_id", claimId);
      formData.append("status", "Paid");
      formData.append("paid_by", paidBy || "LocalTester");

      try {
        const response = await fetch("http://localhost<?= hr3_url() ?>/api/claimsApi.php", {
          method: "PUT",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded"
          },
          body: formData.toString()
        });

        const text = await response.text();
        console.log("Raw API Response:", text);

        let data;
        try {
          data = JSON.parse(text);
        } catch (e) {
          alert("⚠️ Invalid JSON returned. Check console for raw output.");
          console.error("Response was:", text);
          return;
        }

        if (response.ok && data.status === "success") {
          alert("✅ " + data.message + "\nClaim ID: " + data.claim_id);
        } else {
          alert("❌ " + (data.error || "Unknown error"));
        }
      } catch (err) {
        console.error("Fetch Error:", err);
        alert("⚠️ Failed to connect to API");
      }
    }
  </script>
</head>
<body style="font-family: Arial; margin: 40px;">
  <h2>💰 Mark Claim as Paid (Local Test)</h2>
  <p>Enter the <b>Claim ID</b> that currently has <code>status = Approved</code>.</p>

  <label>Claim ID:</label><br>
  <input type="text" id="claim_id" placeholder="e.g., claim_68e7672738a46" style="width: 350px; padding: 6px;"><br><br>

  <label>Paid By:</label><br>
  <input type="text" id="paid_by" placeholder="e.g., Finance User" style="width: 350px; padding: 6px;"><br><br>

  <button onclick="markAsPaid()" style="padding: 10px 20px; background: #007bff; color: #fff; border: none; border-radius: 4px; cursor: pointer;">
    Mark as Paid
  </button>
</body>
</html>
