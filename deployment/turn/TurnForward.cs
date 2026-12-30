// ส่งต่อพอร์ต TURN (UDP + TCP) จากเครื่องแม่ Windows เข้า VM รีเลย์ — แยกจากตัวส่งต่อของห้องประชุม ล่มก็ไม่ลากกัน
// คอมไพล์: csc /optimize+ /out:TurnForward.exe TurnForward.cs
// ใช้:     TurnForward.exe <ไอพีที่รับ> <ไอพีของ VM> [พอร์ต=3478]
using System; using System.Collections.Concurrent; using System.Diagnostics; using System.IO; using System.Net; using System.Net.Sockets; using System.Threading; using System.Threading.Tasks;

class TurnForward {
    const int SIO_UDP_CONNRESET = -1744830452;
    const int MaxFlows = 1000, MaxFlowsPerIp = 60, IdleSeconds = 120, MaxTcp = 500;

    class Flow { public Socket Up; public IPEndPoint Client; public long Last; }
    static readonly ConcurrentDictionary<IPEndPoint, Flow> flows = new ConcurrentDictionary<IPEndPoint, Flow>();
    static readonly ConcurrentDictionary<IPAddress, int> perIp = new ConcurrentDictionary<IPAddress, int>();
    static long packetsIn, packetsOut, refused; static int tcp;

    static long Now() { return Stopwatch.GetTimestamp() / Stopwatch.Frequency; }

    static Socket Udp(int buffer) {
        var s = new Socket(AddressFamily.InterNetwork, SocketType.Dgram, ProtocolType.Udp);
        s.IOControl(SIO_UDP_CONNRESET, new byte[4], null);
        s.ReceiveBufferSize = buffer; s.SendBufferSize = buffer;
        return s;
    }

    // แพ็กเก็ตแรกของผู้ใช้ TURN ต้องเป็น STUN เสมอ อย่างอื่นไม่เปิดช่องให้ (กันยิงมั่วจนช่องเต็ม)
    static bool IsStun(byte[] b, int n) {
        return n >= 20 && (b[0] & 0xC0) == 0 && b[4] == 0x21 && b[5] == 0x12 && b[6] == 0xA4 && b[7] == 0x42;
    }

    static Flow Open(Socket server, IPEndPoint client, IPEndPoint target) {
        int mine = perIp.AddOrUpdate(client.Address, 1, (k, v) => v + 1);
        if (flows.Count >= MaxFlows || mine > MaxFlowsPerIp) { Release(client.Address); return null; }
        var f = new Flow { Up = Udp(1 << 20), Client = client, Last = Now() };
        f.Up.Connect(target);
        if (!flows.TryAdd(client, f)) { f.Up.Close(); Release(client.Address); flows.TryGetValue(client, out f); return f; }
        new Thread(() => {
            var buf = new byte[2048];
            while (true) {
                try {
                    int n = f.Up.Receive(buf);
                    server.SendTo(buf, n, SocketFlags.None, f.Client); Interlocked.Increment(ref packetsOut);
                } catch (ObjectDisposedException) { return; }
                catch (SocketException e) { if (e.SocketErrorCode == SocketError.Interrupted || e.SocketErrorCode == SocketError.NotSocket) return; }
            }
        }, 256 * 1024) { IsBackground = true, Priority = ThreadPriority.AboveNormal }.Start();
        return f;
    }

    static void Release(IPAddress ip) {
        if (perIp.AddOrUpdate(ip, 0, (k, v) => v - 1) <= 0) { int zero; perIp.TryRemove(ip, out zero); }
    }

    static void RunUdp(IPAddress listen, int port, IPEndPoint target) {
        var server = Udp(8 << 20); server.Bind(new IPEndPoint(listen, port));
        new Thread(() => {
            while (true) {
                Thread.Sleep(5000); long now = Now();
                foreach (var kv in flows) if (now - kv.Value.Last > IdleSeconds) { Flow f; if (flows.TryRemove(kv.Key, out f)) { f.Up.Close(); Release(kv.Key.Address); } }
            }
        }) { IsBackground = true }.Start();
        for (int t = 0; t < 2; t++) new Thread(() => {
            var buf = new byte[2048];
            while (true) {
                try {
                    EndPoint from = new IPEndPoint(IPAddress.Any, 0);
                    int n = server.ReceiveFrom(buf, ref from); var client = (IPEndPoint) from; Flow f;
                    if (!flows.TryGetValue(client, out f)) {
                        f = IsStun(buf, n) ? Open(server, client, target) : null;
                        if (f == null) { Interlocked.Increment(ref refused); continue; }
                    }
                    f.Last = Now(); f.Up.Send(buf, n, SocketFlags.None); Interlocked.Increment(ref packetsIn);
                } catch (SocketException) { } catch (ObjectDisposedException) { }
            }
        }) { IsBackground = true, Priority = ThreadPriority.AboveNormal }.Start();
    }

    static async Task Copy(NetworkStream a, NetworkStream b) {
        var buf = new byte[16384]; int n;
        while ((n = await a.ReadAsync(buf, 0, buf.Length).ConfigureAwait(false)) > 0) await b.WriteAsync(buf, 0, n).ConfigureAwait(false);
    }

    static async void RunTcp(IPAddress listen, int port, IPEndPoint target) {
        var l = new TcpListener(listen, port); l.Start(256);
        while (true) {
            TcpClient c = null;
            try { c = await l.AcceptTcpClientAsync().ConfigureAwait(false); if (tcp >= MaxTcp) { c.Close(); Interlocked.Increment(ref refused); continue; } Handle(c, target); }
            catch (Exception) { if (c != null) c.Close(); }
        }
    }

    static async void Handle(TcpClient c, IPEndPoint target) {
        Interlocked.Increment(ref tcp); var up = new TcpClient();
        try {
            c.NoDelay = true; up.NoDelay = true; c.Client.SetSocketOption(SocketOptionLevel.Socket, SocketOptionName.KeepAlive, true);
            await up.ConnectAsync(target.Address, target.Port).ConfigureAwait(false);
            await Task.WhenAny(Copy(c.GetStream(), up.GetStream()), Copy(up.GetStream(), c.GetStream())).ConfigureAwait(false);
        } catch (Exception) { }
        finally { c.Close(); up.Close(); Interlocked.Decrement(ref tcp); }
    }

    static void Main(string[] a) {
        var listen = IPAddress.Parse(a[0]); int port = a.Length > 2 ? int.Parse(a[2]) : 3478;
        var target = new IPEndPoint(IPAddress.Parse(a[1]), port);
        ThreadPool.SetMinThreads(32, 32);
        RunUdp(listen, port, target); RunTcp(listen, port, target);
        string stats = Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "stats.txt");
        while (true) {
            Thread.Sleep(15000);
            try { File.WriteAllText(stats, DateTime.Now.ToString("s") + " udp=" + flows.Count + " tcp=" + tcp + " in=" + packetsIn + " out=" + packetsOut + " refused=" + refused); } catch (Exception) { }
        }
    }
}
